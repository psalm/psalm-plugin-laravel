<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Validation;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\FunctionLikeAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Codebase\TaintFlowGraph;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\DataFlow\TaintSource;
use Psalm\Plugin\EventHandler\AddTaintsInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterFunctionLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterFunctionLikeAnalysisEvent;
use Psalm\Plugin\EventHandler\RemoveTaintsInterface;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TNumericString;
use Psalm\Type\Union;

// @todo-by https://github.com/vimeo/psalm/issues/11765 drop the re-sourcing of validated reads, Psalm will keep the stub source
/**
 * Applies taint to validated request data — the *mechanism* side. The
 * interpretation ("is this a validated field read, which rule governs it?")
 * lives in {@see ValidatedFieldReadResolver}; this handler asks it once per
 * direction and translates the answer into Psalm taint events. Every syntax
 * (keyed accessor, `ValidatedInput` accessor, magic property #1016, tracked
 * inline-validate variable) flows through that one path — no per-syntax branch.
 *
 *   1. addTaints re-introduces the source dropped by a type override
 *      ({@see ValidatedTypeHandler} / {@see FormRequestPropertyHandler}). For
 *      `$req->email` (undeclared, rule guarantees presence),
 *      FormRequestPropertyHandler's `doesPropertyExist()` claims it before
 *      Psalm ever reaches `Request::__get`, so that stub's own source can't
 *      apply; the re-source is the only thing tainting the read.
 *   2. removeTaints applies the rule's per-field escape (e.g. `email` → safe
 *      for header/cookie).
 *   3. afterExpressionAnalysis sources the array from the `@method` pseudo-methods
 *      `$req->validate()` and `$req->validateWithBag()`, which no stub source covers. Not through
 *      addTaints: Psalm asks that hook about the target of `$data = $req->validate([...])`, never
 *      about the call.
 *
 * Escape soundness assumes validation ran against the same data pool the
 * accessor reads (true for an injected FormRequest via ValidatesWhenResolvedTrait).
 * It can be unsound when a subclass merges raw content / overrides validationData(),
 * when the read precedes validation (prepareForValidation/rules/authorize), or
 * under precognition. Prefer validated()/safe()->input() in security paths.
 *
 * Not handled (deliberate): transport-specific reads (query/post/json/cookie/
 * server/header/file) — a rule key need not describe them; and cast accessors
 * (integer/float/…) — not taint sources.
 *
 * Architecture follows {@see \Psalm\Internal\Provider\AddRemoveTaints\HtmlFunctionTainter}.
 */
final class ValidationTaintHandler implements
    AddTaintsInterface,
    RemoveTaintsInterface,
    AfterExpressionAnalysisInterface,
    AfterFunctionLikeAnalysisInterface,
    AfterFileAnalysisInterface
{
    /** Position of the `$rules` argument by lowercase method name. */
    private const INLINE_VALIDATE_RULES_POSITION = ['validate' => 0, 'validatewithbag' => 1];

    /**
     * PropertyFetch node IDs already sourced by {@see addTaints}. A fetch passed
     * as a call argument is dispatched twice (property-read pass in
     * `AtomicPropertyFetchAnalyzer` + argument-binding pass in `ArgumentAnalyzer`)
     * with the same node; emitting the source on both doubles the sink reports.
     * Method calls don't hit this (the two sites pass different exprs). Keyed by
     * `spl_object_id`, bounded per file/function-like (see the flush hooks).
     *
     * @var array<int, true>
     */
    private static array $addTaintsSourcedPropertyFetchIds = [];

    /**
     * Re-source the taint a validated read carries, when the stub source was
     * dropped by a type override, or never reached at all because
     * FormRequestPropertyHandler's `doesPropertyExist()` claims an undeclared,
     * presence-guaranteed property before Psalm gets to `Request::__get`
     * (e.g. `$req->email`).
     */
    #[\Override]
    public static function addTaints(AddRemoveTaintsEvent $event): array
    {
        $read = ValidatedFieldReadResolver::resolve($event);

        if (!$read instanceof \Psalm\LaravelPlugin\Handlers\Validation\ValidatedFieldRead || $read->sourceTaints === []) {
            return [];
        }

        // Property fetches double-dispatch the same node (read pass + argument
        // pass); emit the source only once per node to avoid duplicate sink
        // reports. See {@see $addTaintsSourcedPropertyFetchIds}.
        $expr = $event->getExpr();

        if ($expr instanceof PropertyFetch) {
            $exprId = \spl_object_id($expr);

            if (isset(self::$addTaintsSourcedPropertyFetchIds[$exprId])) {
                return [];
            }

            self::$addTaintsSourcedPropertyFetchIds[$exprId] = true;
        }

        return $read->sourceTaints;
    }

    /**
     * Remove the taint kinds the field's validation rule guarantees cannot be
     * present in the value.
     */
    #[\Override]
    public static function removeTaints(AddRemoveTaintsEvent $event): array
    {
        return ValidatedFieldReadResolver::resolve($event)?->removedTaints ?? [];
    }

    /**
     * Source the array returned by an inline `validate([...])`, one source per validated field so
     * that `$data['email']` keeps the escape of its rule. The whole array is tainted when the rules
     * don't name every key.
     *
     * @inheritDoc
     */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
            return null;
        }

        $method = $expr->name->toLowerString();
        $rulesPosition = self::INLINE_VALIDATE_RULES_POSITION[$method] ?? null;

        if ($rulesPosition === null || $expr->isFirstClassCallable()) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        // Psalm 6 has no Codebase::addTaintPath() or tracksTaintFlow(): the graph of the statements is written directly.
        $graph = $source instanceof StatementsAnalyzer ? $source->data_flow_graph : null;

        if (!$graph instanceof TaintFlowGraph
            || ValidationCallerResolver::resolveCallerClass($expr, $source, $codebase, \Illuminate\Http\Request::class) === null
        ) {
            return null;
        }

        $type = $source->getNodeTypeProvider()->getType($expr);

        if (!$type instanceof Union) {
            return null;
        }

        $location = new CodeLocation($source, $expr);
        $label = 'Illuminate\Http\Request::' . $method;
        $removedTaints = ValidationRuleAnalyzer::getRemovedTaintsFromValidateArgs(
            \array_values($expr->getArgs()),
            $rulesPosition,
            $source->getFQCLN(),
        );

        if ($removedTaints === null) {
            $array = self::addSource($graph, $label, $location, ValidationRuleAnalyzer::allInputTaints());
            $source->getNodeTypeProvider()->setType($expr, $type->addParentNodes([$array->id => $array]));

            return null;
        }

        $array = DataFlowNode::getForAssignment($label, $location);
        $graph->addNode($array);

        $shape = $type->isSingle() ? $type->getSingleAtomic() : null;

        foreach ($removedTaints as $field => $removed) {
            $fieldType = $shape instanceof TKeyedArray ? $shape->properties[$field] ?? null : null;

            if ($fieldType instanceof Union && self::holdsOnlyNumbers($fieldType)) {
                continue;
            }

            $taints = \array_values(\array_diff(ValidationRuleAnalyzer::allInputTaints(), $removed));

            if ($taints !== []) {
                $node = self::addSource($graph, $label . "['" . $field . "']", $location, $taints);
                $graph->addPath($node, $array, "arrayvalue-assignment-'" . $field . "'");
            }
        }

        $source->getNodeTypeProvider()->setType($expr, $type->addParentNodes([$array->id => $array]));

        return null;
    }

    /**
     * Whether a validated array is closed and holds only numbers and booleans (`['profile' => 'array', 'profile.id' =>
     * 'integer']`). Psalm 7 drops the taint of such a type itself, Psalm 6 does so for a scalar only.
     *
     * @psalm-mutation-free
     */
    private static function holdsOnlyNumbers(Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TKeyedArray) {
                $rest = $atomic->fallback_params;

                // The keys of an open map come from the client
                if ($rest !== null && (!$atomic->is_list || !self::holdsOnlyNumbers($rest[1]))) {
                    return false;
                }

                foreach ($atomic->properties as $property) {
                    if (!self::holdsOnlyNumbers($property)) {
                        return false;
                    }
                }
            } elseif (!$atomic instanceof TInt && !$atomic instanceof TFloat && !$atomic instanceof TBool
                && !$atomic instanceof TNull && !$atomic instanceof TNumericString
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Not Codebase::addTaintSource(): on Psalm 6 its ID is the label alone, so two calls would share one source.
     *
     * @param list<string> $taints
     */
    private static function addSource(TaintFlowGraph $graph, string $label, CodeLocation $location, array $taints): TaintSource
    {
        $source = TaintSource::getForAssignment($label, $location);
        $source->taints = $taints;
        $graph->addSource($source);

        return $source;
    }

    /**
     * Flush the source markers at function-like end to bound the footprint.
     * Entries aren't function-stamped, so flush all; later functions re-populate.
     *
     * @inheritDoc
     */
    #[\Override]
    public static function afterStatementAnalysis(AfterFunctionLikeAnalysisEvent $event): ?bool
    {
        if ($event->getStatementsSource() instanceof FunctionLikeAnalyzer) {
            self::$addTaintsSourcedPropertyFetchIds = [];
        }

        return null;
    }

    /**
     * Backstop flush at file scope. Catches top-level markers the per-function
     * flush never visits, and prevents `spl_object_id` reuse across files (ASTs
     * are GC'd per file) from colliding a stale marker with a fresh PropertyFetch
     * — which would silently drop the source on a legitimate read.
     *
     * @inheritDoc
     */
    #[\Override]
    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        self::$addTaintsSourcedPropertyFetchIds = [];
    }
}
