<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;
use Psalm\Plugin\EventHandler\RemoveTaintsInterface;
use Psalm\Type\Atomic\Scalar;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * Removes the `sql` taint from the PDO-bound positions of a where-family `$column` ARRAY argument —
 * `where(['status_id' => $userValue])` (#734 / #733) and `where([['name', 'LIKE', $userValue]])`
 * (#1300).
 *
 * The stubs keep `@psalm-taint-sink sql $column` on the where family: correct for the string form
 * `where($column)` (interpolated as a raw identifier), wrong for most of the array form, which routes
 * through `Illuminate\Database\Query\Builder::addArrayOfWheres()`:
 *
 * ```php
 * foreach ($column as $key => $value) {
 *     if (is_numeric($key) && is_array($value)) {
 *         $query->{$method}(...array_values($value), boolean: $boolean);
 *     } else {
 *         $query->{$method}($key, '=', $value, $boolean);
 *     }
 * }
 * ```
 *
 * So only two positions reach SQL as a raw identifier: the array KEY on the `else` branch, and — on
 * the nested branch — `array_values()` ordinal 0 (`$column`). Ordinals 1 and 2 are safe: `$value` is
 * PDO-bound via `addBinding()`, and `$operator` is either matched against Laravel's operator
 * whitelist or demoted to a bound value by `invalidOperator()`. Everything else keeps the sink,
 * including ordinal 3 and beyond — see {@see recordNestedConditionPositions}.
 *
 * ## Why call-site scoped
 *
 * The strip happens at the argument node rather than via a stub `@psalm-taint-specialize` (which would
 * silently break `@psalm-flow` of non-SQL taint through the value positions — guarded by
 * TaintedShellWhereValueFlowPreserved.phpt), because {@see AddRemoveTaintsEvent} carries no method id
 * or argument offset, and Psalm dispatches {@see removeTaints} from ~17 analyzers (assignment, return,
 * fetches, …). An UNSCOPED strip of every sealed string-key map (superseded PR #1218) therefore caused
 * false NEGATIVES — a map whose value flowed out via `$map['k']` or a return lost its taint.
 *
 * So {@see beforeExpressionAnalysis} records the nodes of each where-family first argument, and
 * {@see removeTaints} strips only those exact nodes, while the same value used elsewhere keeps taint.
 *
 * ## Two recording modes
 *
 * - **Element-wise** ({@see recordBoundValuePositions}) for an array LITERAL argument: each
 *   `ArrayItem` that {@see addArrayOfWheres} maps onto a bound position is recorded, so a tainted
 *   value dies at its own `arrayvalue-assignment` edge and never reaches the argument node, while a
 *   tainted column position still flows through. This is what makes #1300's nested form precise —
 *   for BOTH a `MethodCall`/`NullsafeMethodCall` receiver and a `StaticCall` one (`Model::where(...)`),
 *   which the pseudo-method path does route through the same stub sink, contrary to an earlier
 *   assumption (#1300).
 * - **Whole-argument** ({@see isBoundValueMap}) for everything else (a variable, a call result): a
 *   type-level check that only accepts the sealed all-string-key map, where every element is a value.
 *
 * Both modes gate on the receiver: {@see isLaravelBuilder} (checked once the receiver's type exists,
 * at strip time) for `MethodCall`/`NullsafeMethodCall`, or {@see isStaticReceiverLaravelBound}
 * (checked eagerly at record time, since a `StaticCall`'s receiver is a class NAME, not a typed
 * expression) for `StaticCall`. A project's own class exposing a `where()` static method is not
 * `addArrayOfWheres()` and keeps the sink either way (#1306, #1300). Ancestry alone is not enough
 * for `StaticCall`, though: a Model subclass can declare its OWN concrete static `where()`, which
 * PHP dispatches to directly, never reaching `__callStatic`/`addArrayOfWheres` — so
 * {@see isStaticReceiverLaravelBound} additionally requires the called method to have no real
 * (non-pseudo) declaration outside `Illuminate\` itself (#1300).
 *
 * ### Why a dynamic key records nothing
 *
 * `ArrayAnalyzer` dispatches BOTH the key edge and the value edge of an element with the same
 * `ArrayItem` node, and {@see AddRemoveTaintsEvent} cannot tell them apart. For `[$key => $value]`
 * the key IS the column, so stripping the item to spare its bound value would also strip the genuine
 * identifier sink — `where([$userInput => 1])` must keep flagging. Such items are left alone: their
 * value keeps a false positive it already had, and no true positive is lost.
 *
 * ### Why a numeric-key strip is gated on a scalar value type
 *
 * `is_numeric($key) && is_array($value)` dispatches on the RUNTIME value, so `$row = [$userInput];
 * where([$row])` is the nested form with a raw column at ordinal 0 even though the literal's element
 * is not an array literal. The AST cannot see that, so {@see isScalarValued} requires the element's
 * inferred type to be scalar-or-null before a numeric-key element is stripped.
 *
 * ### Why a failed `StaticCall` gate actively clears, not just skips
 *
 * A trait method's `static::where([...])` is reanalysed once per class using the trait, reusing
 * the SAME AST nodes each time (traits are parsed once). If an earlier pass recorded ids under a
 * Model `$context->self` and a later pass's receiver then fails {@see isStaticReceiverLaravelBound}
 * (a non-Model, non-builder using class), the ids from the earlier pass would otherwise survive and
 * wrongly strip taint under the later pass — {@see clearRecordedPositions} unsets them right where
 * the gate fails, so the corridor heals regardless of which pass runs first (#1300).
 *
 * ## Why the flush is per-FILE, not per-function-like
 *
 * The record→read gap spans a whole call's analysis — receiver first (MethodCallAnalyzer descends
 * `$stmt->var`), then every argument expression, then `processTaintedness`. A closure or arrow-fn in
 * the receiver chain or among the map values completes a FunctionLikeAnalyzer inside that gap, so a
 * per-function-like flush would wipe the record before the argument is read and the #734 FP would
 * return. (Contrast {@see \Psalm\LaravelPlugin\Handlers\Validation\ValidationTaintHandler}, whose dedup
 * set has a record→read gap within a single expression and so flushes per function-like safely.)
 * Flushing at file START ({@see beforeAnalyzeFile}) instead survives a mid-file analysis throw (an
 * end-of-file flush would leave stale records). It does NOT bound a record's lifetime on its own,
 * which is why both maps are keyed weakly on the node object rather than on its `spl_object_id`:
 * Psalm parses, analyses and frees whole foreign ASTs while the current file is still being analysed
 * (`ProjectAnalyzer::getMethodMutations()`, reached from `CallAnalyzer::collectSpecialInformation()`
 * whenever a context collects mutations or initialisations, and `ClassLikes::getTraitNode()`, which
 * keeps only the `Trait_` node of the file it parsed) and dispatches no `BeforeFileAnalysisEvent` for
 * them. Those bodies do reach {@see beforeExpressionAnalysis}, so an id-keyed record could outlive
 * its node; PHP then reissues the freed handle and an unrelated later node hits the stale record. A
 * stale hit STRIPS `sql` taint, so that collision is a missed injection, not a false positive.
 *
 * Retirement: the method id and argument offset already exist at `ArgumentAnalyzer::processTaintedness()`
 * where the event is built; if an upstream PR adds them to {@see AddRemoveTaintsEvent}, the
 * Before-hook shim retires and {@see removeTaints} gates on the event field. Same auto-retiring
 * pattern as {@see \Psalm\LaravelPlugin\Handlers\Support\ConditionableWhenHandler}. Refs #1300, #734,
 * #733, PR #1218.
 *
 * This is the 3.x (Psalm 6) port of the master handler (PR #1221 / #1300 / #1306); the only delta is
 * the Psalm 6 RemoveTaints API, where {@see removeTaints} and {@see removeElementTaints} return a
 * `list<string>` of taint kinds instead of the Psalm 7 int bitmask.
 */
final class WhereColumnTaintHandler implements
    BeforeExpressionAnalysisInterface,
    RemoveTaintsInterface,
    BeforeFileAnalysisInterface
{
    /**
     * Where-family methods that carry `@psalm-taint-sink sql $column` AND whose array form Laravel
     * routes through `Builder::addArrayOfWheres()` (verified vs Laravel 13.19: `where` Builder.php:944
     * `is_array` → `addArrayOfWheres`; `orWhere`/`orWhereNot` delegate; `whereNot` wraps a nested
     * `where`; `firstWhere` → `where(...)->first()`).
     *
     * EXCLUDED (their array element is a column, so the sink must stand): `having`/`orHaving` (no
     * `is_array` branch — array column compiles raw); `whereAll`/`whereAny`/`whereNone` and their
     * or-variants `orWhereAll`/`orWhereAny`/`orWhereNone` (all carry `sql $columns` over arrays that
     * are lists of column NAMES, so `whereAll(['col' => $tainted])` correctly keeps flagging);
     * `orderBy` (no keyed-map form).
     */
    /**
     * Receiver classes whose `where()` really is `addArrayOfWheres()`. Lowercase, matched by exact
     * name or inheritance, so custom builders and relations qualify while a project's own class that
     * merely exposes a `where()` method does not.
     */
    private const BUILDER_CLASSES = [
        'illuminate\database\query\builder',
        'illuminate\database\eloquent\builder',
        'illuminate\database\eloquent\relations\relation',
    ];

    private const WHERE_MAP_METHODS = [
        'where' => true,
        'orwhere' => true,
        'wherenot' => true,
        'orwherenot' => true,
        'firstwhere' => true,
    ];

    /**
     * Each recorded where-family first-argument node, consumed by
     * {@see removeTaints}. The value is the call's receiver node for a `MethodCall`/
     * `NullsafeMethodCall` — checked against {@see isLaravelBuilder} at strip time, once its type
     * exists, since it is unresolved at record time (see {@see beforeExpressionAnalysis}) — or `null`
     * for a `StaticCall` already verified Model/builder-bound at record time by
     * {@see isStaticReceiverLaravelBound} (#1306, #1300). Flushed per file at {@see beforeAnalyzeFile}
     * (NOT per function-like — the record→read gap spans a closure-bearing call's whole analysis; see
     * the class docblock). A stale record would wrongly STRIP taint, so the weak keying described in
     * the class docblock is load-bearing; the per-file flush only caps the footprint.
     *
     * The receiver is wrapped in a shape rather than stored bare, because `WeakMap::offsetExists()`
     * is `isset`-shaped: a bare `null` value (the already-verified `StaticCall` path) would read back
     * as absent.
     *
     * @psalm-var \WeakMap<object, array{receiver: Expr|null}>|null
     */
    private static ?\WeakMap $whereColumnArguments = null;

    /**
     * Each `ArrayItem` of a where-family array LITERAL that `addArrayOfWheres`
     * maps onto a PDO-bound position, against the two things {@see removeTaints} still has to check
     * once types exist: `scalar_gated` demands the element cannot hold an array at runtime — only the
     * OUTER numeric-key element ({@see recordBoundValuePositions}) sets this true, since only there
     * does a runtime array re-dispatch onto the raw-column nested branch; the INNER nested-condition
     * value ordinal ({@see recordNestedConditionPositions}) sets it false and always strips, since
     * `addBinding()` runs on it unconditionally (the one runtime exception, an `ExpressionContract`
     * from `DB::raw()`, is already flagged at its own construction sink, not here — see that method's
     * docblock) — and `receiver` is the call's receiver node, whose type must resolve to a Laravel
     * builder, or `null` for a `StaticCall` already verified Model/builder-bound at record time by
     * {@see isStaticReceiverLaravelBound}, which skips that check. Keyed and flushed with
     * {@see $whereColumnArguments}; the value is always a shape here, so it needs no `null` wrapper.
     *
     * @psalm-var \WeakMap<object, array{scalar_gated: bool, receiver: Expr|null}>|null
     */
    private static ?\WeakMap $boundValuePositions = null;

    /**
     * `new \WeakMap()` alone infers `WeakMap<object, mixed>`, so each value shape is pinned in its
     * own factory rather than at every construction site.
     *
     * @return \WeakMap<object, array{receiver: Expr|null}>
     *
     * @psalm-pure
     */
    private static function newArgumentMap(): \WeakMap
    {
        /** @psalm-var \WeakMap<object, array{receiver: Expr|null}> $map */
        $map = new \WeakMap();

        return $map;
    }

    /**
     * @return \WeakMap<object, array{scalar_gated: bool, receiver: Expr|null}>
     *
     * @psalm-pure
     */
    private static function newPositionMap(): \WeakMap
    {
        /** @psalm-var \WeakMap<object, array{scalar_gated: bool, receiver: Expr|null}> $map */
        $map = new \WeakMap();

        return $map;
    }

    /**
     * Record the first-argument node id of a where-family call before its arguments are descended
     * into. Never short-circuits.
     */
    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        if (!$expr instanceof MethodCall && !$expr instanceof NullsafeMethodCall && !$expr instanceof StaticCall) {
            return null;
        }

        // Gate on the taint run via the Codebase property (declared `?TaintFlowGraph`, so this
        // instanceof is its null-check) — it is set for the whole taint run. Do NOT gate on the
        // statements-analyzer's `data_flow_graph`: it is the wrong object to key on (Psalm 7 wraps it in
        // a CombinedFlowGraph under taint + unused-var runs; even on Psalm 6, where no such wrapper
        // exists, the Codebase property is the run-wide signal the master handler uses).
        if (!$event->getCodebase()->taint_flow_graph instanceof \Psalm\Internal\Codebase\TaintFlowGraph) {
            return null;
        }

        if (!$expr->name instanceof Identifier) {
            return null;
        }

        if (!isset(self::WHERE_MAP_METHODS[\strtolower($expr->name->name)])) {
            return null;
        }

        // getArgs() throws on a first-class callable (`where(...)`).
        if ($expr->isFirstClassCallable()) {
            return null;
        }

        $args = $expr->getArgs();

        if (!isset($args[0]) || $args[0]->unpack) {
            return null;
        }

        // `getArgs()[0]` is written-order first, so a named first arg need not be the `$column` slot.
        // All five allowlisted methods name their first parameter `$column` (verified against the three
        // sink stubs and vendor Laravel), so only record when the first arg is positional or `column:`.
        // A map passed as `value:` (written first) would otherwise be stripped on that VALUE edge — an
        // exotic false negative via `@psalm-flow ($operator, $value) -> return`; missing the FP fix on
        // `where(boolean: 'and', column: $map)` is the safe direction. (Not phpt-covered: the corridor
        // flows through the shared, non-specialized `where` value->return node, so a keep-taint test
        // contaminates the batch, while a specialized `firstWhere` variant has its sql escaped and is
        // vacuous. The guard is by-construction and teeth-checked manually.)
        if ($args[0]->name !== null && $args[0]->name->toLowerString() !== 'column') {
            return null;
        }

        $argument = $args[0]->value;

        // A StaticCall's receiver is a class NAME, not an expression with an inferable type, so both
        // the whole-argument strip ({@see isBoundValueMap} in removeTaints) and the element-wise one
        // ({@see recordBoundValuePositions}) need the SAME gate resolved here, at record time — the
        // method name alone does not mean Laravel: a project's own `ReportQuery::where(array $parts)`
        // is not `addArrayOfWheres()`. An unresolved class (`$class::where(...)`) or a non-Model,
        // non-builder one records NOTHING at all, keeping the sink on both paths. #1300
        if ($expr instanceof StaticCall) {
            if (!self::isStaticReceiverLaravelBound($expr, $event)) {
                // A trait method's `static::where([...])` is reanalysed once per class using the
                // trait, reusing the SAME AST nodes each time (traits are parsed once). If an
                // earlier pass recorded ids here under a Model `$context->self`, they must not
                // survive into this pass, whose receiver just failed the gate — see
                // {@see clearRecordedPositions}.
                self::clearRecordedPositions($argument);

                return null;
            }

            (self::$whereColumnArguments ??= self::newArgumentMap())
                ->offsetSet($argument, ['receiver' => null]);

            if ($argument instanceof Array_) {
                self::recordBoundValuePositions($argument, null);
            }

            return null;
        }

        // The whole-argument strip needs the same receiver gate as the element-wise one below, for
        // the same reason: a project's own `where(array $parts)` that happens to receive a sealed
        // string-key map is not `addArrayOfWheres()`. The receiver's type is not resolved yet here
        // (this hook fires before MethodCallAnalyzer descends `$stmt->var`), so it is stored and
        // checked at strip time by {@see isLaravelBuilder}.
        (self::$whereColumnArguments ??= self::newArgumentMap())
            ->offsetSet($argument, ['receiver' => $expr->var]);

        if ($argument instanceof Array_) {
            self::recordBoundValuePositions($argument, $expr->var);
        }

        return null;
    }

    /**
     * True when a `StaticCall`'s class resolves to Eloquent's `Model` — the pseudo-method path
     * `Model::where(...)` takes — or one of {@see BUILDER_CLASSES}, AND the called method has no
     * CONCRETE userland declaration overriding that path. Anything else, including an unresolved
     * dynamic class (`$class::where(...)`), `parent` outside a class scope, or a Model subclass that
     * declares its own `where()`, keeps the sink: a project's own class (or a Model subclass with a
     * genuine override) can name a `where()` static method without going through
     * `addArrayOfWheres()`. #1300
     */
    private static function isStaticReceiverLaravelBound(StaticCall $expr, BeforeExpressionAnalysisEvent $event): bool
    {
        $className = self::resolveStaticClassName($expr, $event);

        if ($className === null || !$expr->name instanceof Identifier) {
            return false;
        }

        $codebase = $event->getCodebase();
        $className_lower = \strtolower($className);

        if ($className_lower !== \strtolower(Model::class) && !$codebase->classExists($className)) {
            return false;
        }

        // classExtendsOrImplements/getDeclaringMethodId throw on unpopulated storage — treat as
        // unresolved and keep the sink, mirroring ImplicitQueryBuilderCallHandler::isModelSubclass.
        try {
            if (!self::isModelOrBuilderClass($className, $className_lower, $codebase)) {
                return false;
            }

            // A CONCRETE userland declaration of the called method (a Model subclass overriding
            // `where()` itself, or a project's own class already excluded above) never reaches
            // `addArrayOfWheres()`, so its own sink — if any — must survive. `getDeclaringMethodId`
            // defaults to `with_pseudo: false`, so the plugin's own `@mixin`-injected pseudo-method
            // (Model's forwarding path) is invisible to it and returns null here — only a REAL AST
            // method declaration counts. A method genuinely declared inside `Illuminate\` itself (a
            // real, non-magic method on one of the builder classes) is exempt: that IS
            // `addArrayOfWheres()`.
            $declaringId = $codebase->getDeclaringMethodId($className . '::' . \strtolower($expr->name->name));

            if ($declaringId !== null
                && !\str_starts_with(\strtolower(\explode('::', $declaringId, 2)[0]), 'illuminate\\')
            ) {
                return false;
            }
        } catch (\InvalidArgumentException|UnpopulatedClasslikeException) {
            return false;
        }

        return true;
    }

    /**
     * True when `$className` is Eloquent's `Model` (or a subclass) or one of {@see BUILDER_CLASSES}
     * (or a subclass/implementor). Assumes the caller has already verified `$className` exists.
     *
     * @psalm-pure
     */
    private static function isModelOrBuilderClass(string $className, string $className_lower, \Psalm\Codebase $codebase): bool
    {
        if ($className_lower === \strtolower(Model::class) || $codebase->classExtendsOrImplements($className, Model::class)) {
            return true;
        }

        foreach (self::BUILDER_CLASSES as $builder) {
            if ($className_lower === $builder || $codebase->classExtendsOrImplements($className, $builder)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve a `StaticCall`'s class `Name` to an FQCN, or `null` for a dynamic class expression.
     * `self`/`static` resolve against the enclosing class, `parent` against its parent. Mirrors
     * {@see \Psalm\LaravelPlugin\Handlers\Rules\ImplicitQueryBuilderCallHandler::resolveClassName}.
     */
    private static function resolveStaticClassName(StaticCall $expr, BeforeExpressionAnalysisEvent $event): ?string
    {
        if (!$expr->class instanceof Name) {
            return null;
        }

        if ($expr->class->isSpecialClassName()) {
            return match (\strtolower($expr->class->toString())) {
                'self', 'static' => $event->getContext()->self,
                'parent' => $event->getContext()->parent,
                default => null,
            };
        }

        /** @psalm-var ?string $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');

        return \is_string($resolved) ? $resolved : $expr->class->toString();
    }

    /**
     * Unset any ids previously recorded under `$argument`'s node and — if it is an array literal —
     * its items and one level of nested-condition items, walked structurally rather than by
     * mirroring {@see recordBoundValuePositions}' bound-position logic: over-clearing a position
     * that was never recorded is a safe no-op, so a plain structural walk is enough. Called only
     * when a `StaticCall`'s receiver just failed {@see isStaticReceiverLaravelBound}, to heal the
     * trait-reanalysis corridor documented there.
     */
    private static function clearRecordedPositions(Expr $argument): void
    {
        self::$whereColumnArguments?->offsetUnset($argument);

        if (!$argument instanceof Array_) {
            return;
        }

        foreach ($argument->items as $item) {
            if ($item === null) {
                continue;
            }

            self::$boundValuePositions?->offsetUnset($item);

            if (!$item->value instanceof Array_) {
                continue;
            }

            foreach ($item->value->items as $nested_item) {
                if ($nested_item !== null) {
                    self::$boundValuePositions?->offsetUnset($nested_item);
                }
            }
        }
    }

    /**
     * Remove the `sql` taint when the analysed expression is a bound position of a where-family array
     * literal, or a where-family first argument whose type is the value-binding keyed-map shape (both
     * recorded by {@see beforeExpressionAnalysis}).
     *
     * @return list<string>
     */
    #[\Override]
    public static function removeTaints(AddRemoveTaintsEvent $event): array
    {
        $expr = $event->getExpr();

        // `ArrayAnalyzer` dispatches per element with the `ArrayItem`, every other analyzer with the
        // expression itself, so the node class picks the recording mode. Both checks come before the
        // analyzer instanceof so the empty-set common path stays near-free.
        if ($expr instanceof ArrayItem) {
            return self::removeElementTaints($expr, $event);
        }

        // The load-bearing scoping check #1218 lacked. The recorded value is a shape rather than a
        // bare `Expr|null` because `WeakMap::offsetExists()` is isset-shaped, and a recorded
        // StaticCall argument carries a `null` receiver — see the property docblock.
        $recorded = self::$whereColumnArguments;

        if (!$recorded instanceof \WeakMap || !$recorded->offsetExists($expr)) {
            return [];
        }

        $statements_source = $event->getStatementsSource();

        if (!$statements_source instanceof StatementsAnalyzer) {
            return [];
        }

        $type = $statements_source->node_data->getType($expr);

        if (!$type instanceof Union || !self::isBoundValueMap($type)) {
            return [];
        }

        $recordedArgument = $recorded->offsetGet($expr);

        if ($recordedArgument === null) {
            return [];
        }

        $receiver = $recordedArgument['receiver'];

        // #1306: gate the strip on the receiver, same as removeElementTaints. `null` (StaticCall)
        // was already verified Model/builder-bound at record time — see the property docblock.
        if ($receiver instanceof \PhpParser\Node\Expr && !self::isLaravelBuilder($receiver, $statements_source, $event)) {
            return [];
        }

        return [TaintKind::INPUT_SQL];
    }

    /**
     * `sql` removal for one recorded element of a where-family array literal.
     *
     * @return list<string>
     */
    private static function removeElementTaints(ArrayItem $item, AddRemoveTaintsEvent $event): array
    {
        // offsetGet throws on an absent key, so presence is checked before the read.
        $positions = self::$boundValuePositions;

        if (!$positions instanceof \WeakMap || !$positions->offsetExists($item)) {
            return [];
        }

        $position = $positions->offsetGet($item);

        if ($position === null) {
            return [];
        }

        $statements_source = $event->getStatementsSource();

        if (!$statements_source instanceof StatementsAnalyzer) {
            return [];
        }

        // `null` means a StaticCall already verified Model/builder-bound at record time — see
        // {@see isStaticReceiverLaravelBound}; nothing left to check here.
        if ($position['receiver'] !== null && !self::isLaravelBuilder($position['receiver'], $statements_source, $event)) {
            return [];
        }

        if (!$position['scalar_gated']) {
            return [TaintKind::INPUT_SQL];
        }

        return self::isScalarValued($item, $statements_source) ? [TaintKind::INPUT_SQL] : [];
    }

    /**
     * True when the call's receiver is one of Laravel's query builders, which is what makes
     * `addArrayOfWheres()` the runtime dispatch. Anything else — a project's own class that happens
     * to expose a `where()` method — keeps the sink, as does an unresolved or widened receiver type.
     *
     * Delegates the atomic-level walk to {@see isBuilderUnion}, which additionally tolerates a
     * `TNull` atomic (a null receiver never reaches `addArrayOfWheres()`: a plain `->` fatals
     * before any SQL exists, and `?->` skips the call outright — see `MethodCallAnalyzer`, which
     * emits `PossiblyNullReference` for a nullable receiver but never removes the `TNull` atomic
     * before dispatching this handler). A `TNamedObject` or `TTemplateParam` may prove Builder
     * ancestry through its base or any intersection `extra_types`: intersection conjuncts refine
     * the same receiver, so one proven Builder component is sufficient. A template first checks its
     * `as` bound; an unbounded or otherwise non-Builder base may still have a Builder extra type. #1339
     *
     * Not mutation-free on Psalm 6: `NodeDataProvider::getType()` is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function isLaravelBuilder(
        Expr $receiver,
        StatementsAnalyzer $statements_source,
        AddRemoveTaintsEvent $event,
    ): bool {
        $type = $statements_source->node_data->getType($receiver);

        if (!$type instanceof Union) {
            return false;
        }

        return self::isBuilderUnion($type, $event->getCodebase());
    }

    /**
     * True when every atomic of `$type` is either a `TNull` (skipped, never disqualifying on its
     * own) or a Laravel builder. A named or template atomic proves that through its base or local
     * intersection `extra_types`; a template base recurses into its `as` bound. At least one atomic
     * must actually match, so an all-null union (unreachable in practice, since the call itself could
     * not have resolved) still returns false instead of vacuously true.
     *
     * An unbounded template's `as` widens to `mixed`, which cannot prove the receiver dispatch.
     * But it may have an independently proven Builder intersection component. No extra type is
     * treated as a Union branch or required alongside the others: all are AND-conjunct refinements
     * of the same runtime receiver.
     *
     * @psalm-mutation-free
     */
    private static function isBuilderUnion(Union $type, \Psalm\Codebase $codebase): bool
    {
        $has_builder = false;

        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if (!$atomic instanceof TNamedObject && !$atomic instanceof TTemplateParam) {
                return false;
            }

            if (!self::isBuilderAtomic($atomic, $codebase)) {
                return false;
            }

            $has_builder = true;
        }

        return $has_builder;
    }

    /**
     * Proves Laravel Builder ancestry for one named or template receiver component. First checks
     * the component's own named base or template bound, then its local intersection extras. Extras
     * are conjuncts of this same receiver, so any one Builder component establishes the dispatch.
     * Recursion stays inside local extras and template bounds; it does not normalize unions.
     *
     * @psalm-mutation-free
     */
    private static function isBuilderAtomic(TNamedObject|TTemplateParam $atomic, \Psalm\Codebase $codebase): bool
    {
        if ($atomic instanceof TTemplateParam) {
            if (self::isBuilderUnion($atomic->as, $codebase)) {
                return true;
            }
        } else {
            foreach (self::BUILDER_CLASSES as $builder) {
                if (\strtolower($atomic->value) === $builder
                    || $codebase->classExtendsOrImplements($atomic->value, $builder)
                ) {
                    return true;
                }
            }
        }

        foreach ($atomic->extra_types as $extra_type) {
            if (($extra_type instanceof TNamedObject || $extra_type instanceof TTemplateParam)
                && self::isBuilderAtomic($extra_type, $codebase)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record the elements of a where-family array literal that `addArrayOfWheres` binds. Everything
     * not recorded keeps the sink, so every uncertain shape simply falls through.
     */
    private static function recordBoundValuePositions(Array_ $literal, ?Expr $receiver): void
    {
        foreach (self::positionalItems($literal) ?? [] as $item) {
            $key = $item->key;

            // A dynamic key is the column identifier and shares its `ArrayItem` with the value edge;
            // see the class docblock for why the whole element is then left alone.
            if ($key !== null && !$key instanceof String_ && !$key instanceof Int_ && !$key instanceof Float_) {
                continue;
            }

            // An absent key is the auto-incrementing int one. PHP casts an integer-like string key to
            // int, and `addArrayOfWheres` dispatches on `is_numeric($key)`, which additionally covers
            // '1.5' — a string key PHP keeps as-is.
            $numeric_key = !$key instanceof String_ || \is_numeric($key->value);

            if ($item->value instanceof Array_) {
                if ($numeric_key) {
                    self::recordNestedConditionPositions($item->value, $receiver);
                }

                // A string key stays on the `where($key, '=', $value)` branch, which binds the array
                // through `flattenValue()`. Degenerate enough to keep the sink rather than model it.
                continue;
            }

            (self::$boundValuePositions ??= self::newPositionMap())->offsetSet($item, [
                'scalar_gated' => $numeric_key,
                'receiver' => $receiver,
            ]);
        }
    }

    /**
     * Record the bound positions of a nested condition `[[$column, $operator, $value]]`, which
     * `addArrayOfWheres` forwards as `where(...array_values($value), boolean: $boolean)`.
     */
    private static function recordNestedConditionPositions(Array_ $condition, ?Expr $receiver): void
    {
        $items = self::positionalItems($condition) ?? [];

        foreach ($items as $item) {
            // An explicit key can collide with another element's key, which replaces that element in
            // place and leaves the literal one element shorter — `[['name', 0.5 => $x]]` is really
            // `[$x]`, putting a source-ordinal-1 element at `array_values()` ordinal 0, the raw
            // column. Source order is only a reliable parameter position while every key is implicit.
            if ($item->key !== null) {
                return;
            }
        }

        // Ordinal 1 is `$value` only in the two-element form; from three elements on it is
        // `$operator`, which reaches the grammar verbatim whenever `invalidOperator()` accepts it —
        // and `Builder::$operators` is a PUBLIC array a project can append to, so the whitelist is not
        // a guarantee we can rely on. Keep the sink there.
        $value_ordinals = \count($items) === 2 ? [1 => true] : [2 => true];

        foreach ($items as $ordinal => $item) {
            // `array_values()` drops the keys, so the ordinal alone decides the parameter, and ordinal
            // 0 is the raw `$column`. Ordinal 3 would be `$boolean`, which the grammar concatenates
            // verbatim — but it is unreachable: `addArrayOfWheres` passes `boolean:` by name, so a
            // fourth positional element throws "Named parameter $boolean overwrites previous
            // argument" (verified against laravel/framework v12.14.0, below the composer floor, through
            // v13.x). Not stripping it costs nothing and is right if that named argument ever goes.
            if (!isset($value_ordinals[$ordinal])) {
                continue;
            }

            // Unlike the OUTER numeric-key element, this ordinal is unconditionally `addBinding()`-
            // bound — there is no further `is_array()`/`is_numeric()` re-dispatch waiting for it, so
            // it always strips regardless of the value's type (including bare `mixed`, the shape a
            // `Request::__get`/`request()` source (#1301) actually carries — no cast narrows it to a
            // scalar, which used to leave a false positive here). The one runtime exception,
            // `DB::raw()`'s `ExpressionContract` (its `getValue()` the grammar emits verbatim), is
            // already `@psalm-taint-sink sql`-flagged at its OWN construction call, so it does not
            // need a check here too. #1300
            (self::$boundValuePositions ??= self::newPositionMap())->offsetSet($item, [
                'scalar_gated' => false,
                'receiver' => $receiver,
            ]);
        }
    }

    /**
     * The literal's elements when every position is knowable, `null` otherwise. A spread contributes
     * an unknown number of elements under unknown keys, and a null element is the hole the parser
     * reports for a destructuring pattern — either way every following position shifts, so the
     * literal carries no reliable positions at all.
     *
     * @return list<ArrayItem>|null
     *
     * @psalm-mutation-free
     */
    private static function positionalItems(Array_ $literal): ?array
    {
        $items = [];

        foreach ($literal->items as $item) {
            // A by-reference element can be rewritten between this dispatch and the call — a later
            // element's argument may turn it into an array through the reference, moving it onto
            // `addArrayOfWheres`' nested branch where it becomes the raw column.
            if ($item === null || $item->unpack || $item->byRef) {
                return null;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * True when the element cannot hold an array at runtime, which is what keeps it on
     * `addArrayOfWheres`' binding branch. Anything wider (`mixed`, a template, an object) keeps the
     * sink.
     *
     * Not mutation-free on Psalm 6: `NodeDataProvider::getType()` is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function isScalarValued(ArrayItem $item, StatementsAnalyzer $statements_source): bool
    {
        $type = $statements_source->node_data->getType($item->value);

        if (!$type instanceof Union) {
            return false;
        }

        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof Scalar && !$atomic instanceof TNull) {
                return false;
            }
        }

        return true;
    }

    /**
     * Flush the recorded argument ids at file START. This bounds the footprint, prevents cross-file
     * unbounded growth across a run, and — unlike an end-of-file flush — survives a mid-file analysis
     * throw. Collision safety comes from the weak keying, not from this flush: see the class docblock
     * for why an id-keyed record could outlive its node, and why this is per-file rather than
     * per-function-like.
     */
    #[\Override]
    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        self::$whereColumnArguments = self::newArgumentMap();
        self::$boundValuePositions = self::newPositionMap();
    }

    /**
     * True only for the keyed-MAP form `['col' => $value]` — a single, SEALED `TKeyedArray` with all
     * string keys. Any numeric key (int or numeric-string, a list / nested-condition literal) makes an
     * element a column, and an unsealed shape can carry dynamic user-controlled keys — either way the
     * sink must stand.
     *
     * A literal argument is already covered element-wise by then, so this check only ever decides a
     * non-literal one (`$conds = [...]; where($conds)`), where no per-element node exists to record.
     * Hence the coarse numeric-key rejection stays: without the elements it cannot tell the bound
     * `[1 => $value]` from the raw-column `[1 => [$value]]`.
     *
     * @psalm-pure
     */
    private static function isBoundValueMap(Union $type): bool
    {
        if (!$type->isSingle()) {
            return false;
        }

        $atomic = $type->getSingleAtomic();

        // Sealed only, via `fallback_params` not the Psalm-7-only `isSealed()` (3.x backport
        // portability): an unsealed keyed array has extra entries with unknown keys, which become columns.
        if (!$atomic instanceof TKeyedArray || $atomic->fallback_params !== null) {
            return false;
        }

        foreach (\array_keys($atomic->properties) as $key) {
            // Reject int AND numeric-string keys (e.g. '1.5', '01', which PHP keeps as strings),
            // mirroring addArrayOfWheres' own `is_numeric($key)` dispatch. Keeping the sink is the
            // FP-safe direction for the shapes this coarse check cannot separate.
            if (\is_numeric($key)) {
                return false;
            }
        }

        return true;
    }
}
