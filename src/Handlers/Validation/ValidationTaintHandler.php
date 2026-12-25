<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Validation;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\FunctionLikeAnalyzer;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Plugin\EventHandler\AddTaintsInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterFunctionLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterFunctionLikeAnalysisEvent;
use Psalm\Plugin\EventHandler\RemoveTaintsInterface;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * Applies taint to validated request data — the *mechanism* side. The
 * interpretation ("is this a validated field read, which rule governs it?")
 * lives in {@see ValidatedFieldReadResolver}; this handler asks it once per
 * direction and translates the answer into Psalm taint events. Every syntax
 * (keyed accessor, `ValidatedInput` accessor, magic property #1016, tracked
 * inline-validate variable) flows through that one path — no per-syntax branch.
 *
 *   1. addTaints sources `$req->email` (undeclared, rule guarantees presence), which
 *      FormRequestPropertyHandler's `doesPropertyExist()` claims before Psalm ever reaches
 *      `Request::__get`, so that stub's own source can't apply.
 *   2. removeTaints applies the rule's per-field escape (e.g. `email` → safe
 *      for header/cookie).
 *   3. afterExpressionAnalysis sources the array from the `@method` pseudo-methods
 *      `$req->validate()` and `$req->validateWithBag()`, which no stub source covers. Not through
 *      addTaints: Psalm asks that hook about the target of `$data = $req->validate([...])`, never
 *      about the call. It also replaces the stub source of the whole `$formRequest->validated()`
 *      array, which can't tell the fields apart.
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
     * Source a validated read no stub source covers: an undeclared, presence-guaranteed property
     * that FormRequestPropertyHandler's `doesPropertyExist()` claims before Psalm
     * gets to `Request::__get` (e.g. `$req->email`).
     */
    #[\Override]
    public static function addTaints(AddRemoveTaintsEvent $event): int
    {
        $read = ValidatedFieldReadResolver::resolve($event);

        if (!$read instanceof \Psalm\LaravelPlugin\Handlers\Validation\ValidatedFieldRead || $read->sourceTaints === 0) {
            return 0;
        }

        // Property fetches double-dispatch the same node (read pass + argument
        // pass); emit the source only once per node to avoid duplicate sink
        // reports. See {@see $addTaintsSourcedPropertyFetchIds}.
        $expr = $event->getExpr();

        if ($expr instanceof PropertyFetch) {
            $exprId = \spl_object_id($expr);

            if (isset(self::$addTaintsSourcedPropertyFetchIds[$exprId])) {
                return 0;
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
    public static function removeTaints(AddRemoveTaintsEvent $event): int
    {
        return self::withCustomInputTaints(
            ValidatedFieldReadResolver::resolve($event)->removedTaints ?? 0,
            $event->getCodebase(),
        );
    }

    /**
     * Rule masks are built-in kinds only. A rule clearing every one of them
     * (numeric, in, enum, ...) also clears the custom taints psalm.xml
     * aliases into `input`; a partial escape (email, ip) keeps them.
     *
     * @psalm-pure
     */
    private static function withCustomInputTaints(int $removed, Codebase $codebase): int
    {
        return ($removed & TaintKind::ALL_INPUT) === TaintKind::ALL_INPUT
            ? $removed | $codebase->getInputTaints()
            : $removed;
    }

    /**
     * Source the array returned by an inline `validate([...])` or a FormRequest's `validated()`, one
     * source per validated field so that `$data['email']` keeps the escape of its rule. Unreadable or
     * incomplete rules taint the whole array.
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

        if (($rulesPosition === null && $method !== 'validated') || $expr->isFirstClassCallable()) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();

        if (!$codebase->tracksTaintFlow($source)) {
            return null;
        }

        if ($rulesPosition === null) {
            self::sourceValidatedFields($expr, $source, $codebase);

            return null;
        }

        if (ValidationCallerResolver::resolveCallerClass($expr, $source, $codebase, \Illuminate\Http\Request::class) === null) {
            return null;
        }

        $type = $source->getNodeTypeProvider()->getType($expr);

        if (!$type instanceof Union) {
            return null;
        }

        $location = new CodeLocation($source, $expr);
        $label = 'Illuminate\Http\Request::' . $method;
        $rules = ValidationRuleAnalyzer::getRulesFromValidateArgs(
            \array_values($expr->getArgs()),
            $rulesPosition,
            $source->getFQCLN(),
            $open,
        );

        if ($rules === null || $open) {
            $source->getNodeTypeProvider()->setType($expr, $codebase->addTaintSource($type, $label, $location));

            return null;
        }

        $array = self::sourceFields($rules, $label, $location, $source, $codebase);
        $source->getNodeTypeProvider()->setType($expr, $type->addParentNodes([$array->id => $array]));

        return null;
    }

    /**
     * Replaces the stub source of `$formRequest->validated()`. Keeps it when the rules are unreadable
     * or incomplete, the receiver is not one known class, or the class has its own `validated()`.
     */
    private static function sourceValidatedFields(MethodCall $expr, StatementsSource $source, Codebase $codebase): void
    {
        $types = $source->getNodeTypeProvider();
        $type = $types->getType($expr);
        $receiver = $types->getType($expr->var);

        if ($expr->getArgs() !== [] || !$type instanceof Union || !$receiver instanceof Union || \count($receiver->getAtomicTypes()) !== 1) {
            return;
        }

        $class = ValidationCallerResolver::resolveCallerClass($expr, $source, $codebase, \Illuminate\Foundation\Http\FormRequest::class);

        if ($class === null) {
            return;
        }

        try {
            $declaring = $codebase->classlike_storage_provider->get($class)->declaring_method_ids['validated'] ?? null;
        } catch (\InvalidArgumentException) {
            return;
        }

        if ($declaring?->fq_class_name !== \Illuminate\Foundation\Http\FormRequest::class) {
            return;
        }

        $rules = ValidationRuleAnalyzer::getRulesForFormRequest($class, $open);

        if ($rules === null || $rules === [] || $open) {
            return;
        }

        $array = self::sourceFields($rules, $class . '::validated', new CodeLocation($source, $expr), $source, $codebase);
        $types->setType($expr, $type->setParentNodes([$array->id => $array]));
    }

    /**
     * The node of an array with a taint source under each field that its rule leaves tainted.
     *
     * @param array<string, ResolvedRule> $rules
     */
    private static function sourceFields(
        array $rules,
        string $label,
        CodeLocation $location,
        StatementsSource $source,
        Codebase $codebase,
    ): DataFlowNode {
        $array = DataFlowNode::getForAssignment($label, $location);

        foreach (self::fieldTaints($rules, $codebase) as $field => $taints) {
            $fieldType = $codebase->addTaintSource(Type::getMixed(), $label . "['" . $field . "']", $location, $taints);
            // `'*.name' => ...` validates a list: the field is under any key
            $path = $field === '*' ? 'arrayvalue-assignment' : "arrayvalue-assignment-'" . $field . "'";

            foreach ($fieldType->parent_nodes as $node) {
                $codebase->addTaintPath($source, $node, $array, $path);
            }
        }

        return $array;
    }

    /**
     * Taints left in each top-level key of the validated array. Nested rules (`address.city`) share
     * the key of their root, which holds what any of them lets through. A rule on a parent of other
     * rules is skipped: Laravel returns only the listed children.
     *
     * @param array<string, ResolvedRule> $rules
     *
     * @return array<array-key, int> without the fields no taint is left in
     *
     * @psalm-pure
     */
    private static function fieldTaints(array $rules, Codebase $codebase): array
    {
        $parents = [];

        foreach (\array_keys($rules) as $field) {
            $parent = (string) $field;

            while (($dot = \strrpos($parent, '.')) !== false) {
                $parent = \substr($parent, 0, $dot);
                $parents[$parent] = true;
            }
        }

        $taints = [];

        foreach ($rules as $field => $rule) {
            $left = $codebase->getInputTaints() & ~self::withCustomInputTaints($rule->removedTaints, $codebase);

            if ($left !== 0 && !isset($parents[$field])) {
                $root = \explode('.', (string) $field, 2)[0];
                $taints[$root] = ($taints[$root] ?? 0) | $left;
            }
        }

        return $taints;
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
