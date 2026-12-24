<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Validation;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Resolves "is this expression a validated-field read, and which rule governs
 * it?" — the single question {@see ValidationTaintHandler} asks for both the
 * source (addTaints) and escape (removeTaints) sides, so the type narrowing and
 * taint behaviour cannot drift apart.
 *
 * Three front doors feed {@see resolve}:
 *   - keyed accessor — `validated|input|get|string|str|array|collect('key')` on a
 *     FormRequest, `ValidatedInput<FormRequest>`, or a Request that ran inline
 *     `validate([...])` or `validateWithBag()` in the same function;
 *   - magic property — `$req->email`, gated by
 *     {@see FormRequestPropertyHandler::resolveRuleForProperty};
 *   - inline-validate variable — a local bound to one of the above, cached by
 *     {@see InlineValidateRulesCollector} (#834 / #840).
 *
 * Whole-bag sources (`validated()` / `validate([...])` / `validateWithBag()` /
 * `safe()` with no key) resolve to source-only, no escape.
 *
 * @internal
 */
final class ValidatedFieldReadResolver
{
    /**
     * Accessor methods whose single-key form selects a rule-covered field.
     * Stored lowercase because PHP method names are case-insensitive. `public`
     * so {@see InlineValidateRulesCollector} shares one definition (same flow,
     * one extra hop).
     *
     * @internal shared only with {@see InlineValidateRulesCollector}.
     */
    public const KEYED_ACCESSOR_METHODS = ['validated', 'input', 'get', 'string', 'str', 'array', 'collect'];

    /**
     * Every method name relevant to a validated read — the source names
     * (validated/validate/validateWithBag/safe/input) unioned with {@see KEYED_ACCESSOR_METHODS}.
     * Lets {@see fromMethodCall} bail on name before resolving the caller type.
     */
    private const ACCESSOR_METHODS = ['validated', 'validate', 'validatewithbag', 'safe', 'input', 'get', 'string', 'str', 'array', 'collect'];

    /**
     * Recognise the taint event's expression as a validated read. Null for the
     * vast majority (the `instanceof` dispatch bails before any rule lookup).
     */
    public static function resolve(AddRemoveTaintsEvent $event): ?ValidatedFieldRead
    {
        $expr = $event->getExpr();

        if ($expr instanceof PropertyFetch) {
            return self::fromPropertyFetch($event, $expr);
        }

        if ($expr instanceof Variable && \is_string($expr->name)) {
            return self::fromInlineVariable($event, $expr->name);
        }

        if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            return self::fromMethodCall($event, $expr, $expr->name->toLowerString());
        }

        return null;
    }

    /**
     * Method-call front door. One call may be both a source (narrowed return
     * type dropped the stub source) and an escape (literal key selects a rule).
     * The caller class is resolved once and shared by both facets.
     */
    private static function fromMethodCall(AddRemoveTaintsEvent $event, MethodCall $expr, string $method): ?ValidatedFieldRead
    {
        // getArgs() throws on a first-class callable (`$request->input(...)`), which reads no field.
        if (!\in_array($method, self::ACCESSOR_METHODS, true) || $expr->isFirstClassCallable()) {
            return null;
        }

        $formRequest = self::resolveCallerClass($event, \Illuminate\Foundation\Http\FormRequest::class);
        $validatedInput = $formRequest === null ? self::extractFormRequestFromValidatedInput($event) : null;

        $source = self::methodSourcesInput($event, $expr, $method, $formRequest, $validatedInput)
            ? ValidationRuleAnalyzer::allInputTaints()
            : [];
        $escape = self::methodEscape($event, $expr, $method, $formRequest, $validatedInput);

        if ($source === [] && $escape === []) {
            return null;
        }

        return new ValidatedFieldRead($source, $escape);
    }

    /**
     * Source side: the read carries user input whose stub source was dropped by
     * a type override. validate() lives on Request; validated/safe/input narrow
     * on a FormRequest; input() also narrows on ValidatedInput<FormRequest>.
     *
     * @param class-string|null $formRequest
     * @param class-string|null $validatedInput
     */
    private static function methodSourcesInput(
        AddRemoveTaintsEvent $event,
        MethodCall $expr,
        string $method,
        ?string $formRequest,
        ?string $validatedInput,
    ): bool {
        // `@method` pseudo-methods with no stub source
        if ($method === 'validate' || $method === 'validatewithbag') {
            return self::resolveCallerClass($event, \Illuminate\Http\Request::class) !== null;
        }

        if ($formRequest !== null && \in_array($method, ['validated', 'safe', 'input'], true)) {
            return true;
        }

        return $method === 'input' && $validatedInput !== null && $expr->getArgs() !== [];
    }

    /**
     * Escape side: a keyed accessor with a literal key. FormRequest rules() and
     * an inline validate([...]) on the same variable OR their escape bits.
     *
     * @param class-string|null $formRequest
     * @param class-string|null $validatedInput
     *
     * @return list<string>
     */
    private static function methodEscape(
        AddRemoveTaintsEvent $event,
        MethodCall $expr,
        string $method,
        ?string $formRequest,
        ?string $validatedInput,
    ): array {
        if (!\in_array($method, self::KEYED_ACCESSOR_METHODS, true)) {
            return [];
        }

        $key = self::literalKey($event, $expr, $method);

        if ($key === null) {
            return [];
        }

        $removed = [];

        // validated() does not exist on ValidatedInput, so fall back to the
        // ValidatedInput<FormRequest> class only for the other accessors.
        $accessorClass = $formRequest ?? ($method !== 'validated' ? $validatedInput : null);

        // Psalm 6 taints are list<string>, so OR the FormRequest-rules and
        // inline-validate escapes by merging+deduping rather than a bitwise `|`.
        if ($accessorClass !== null) {
            $removed = self::mergeTaints($removed, self::ruleEscape(ValidationRuleAnalyzer::getRulesForFormRequest($accessorClass), $key));
        }

        return self::mergeTaints($removed, self::ruleEscape(self::lookupInlineValidateRules($event, $expr), $key));
    }

    /**
     * Union two taint lists, deduped and re-indexed.
     *
     * @param list<string> $a
     * @param list<string> $b
     * @return list<string>
     *
     * @psalm-pure
     */
    private static function mergeTaints(array $a, array $b): array
    {
        return \array_values(\array_unique(\array_merge($a, $b)));
    }

    /**
     * Escape kinds of the rule keyed by `$key` in `$rules`, or [].
     *
     * @param array<string, ResolvedRule>|null $rules
     * @return list<string>
     *
     * @psalm-pure
     */
    private static function ruleEscape(?array $rules, string $key): array
    {
        if ($rules === null) {
            return [];
        }

        $rule = ValidationRuleAnalyzer::lookupRuleByKey($rules, $key);

        return $rule instanceof ResolvedRule ? $rule->removedTaints : [];
    }

    /**
     * Single literal-string key of a keyed accessor call, or null. See
     * {@see readsOneKey} for the default argument.
     */
    private static function literalKey(AddRemoveTaintsEvent $event, MethodCall $expr, string $method): ?string
    {
        $args = \array_values($expr->getArgs());

        if (!self::readsOneKey($args, $method)) {
            return null;
        }

        $keyArg = ArgUtil::byNameOrPosition($args, 0, 'key');

        if (!$keyArg instanceof Arg) {
            return null;
        }

        $analyzer = $event->getStatementsSource();

        if (!$analyzer instanceof StatementsAnalyzer) {
            return null;
        }

        $type = $analyzer->node_data->getType($keyArg->value);

        if (!$type instanceof Union || !$type->isSingleStringLiteral()) {
            return null;
        }

        return $type->getSingleStringLiteral()->value;
    }

    /**
     * Whether a keyed accessor call reads one key with no default, or with a
     * default written as a literal (`input('sort', 'id')`). Any other default
     * can carry its own taint, which the rule's escape must not strip.
     *
     * Arguments bind by parameter name: `input(default: 'x')` has no key, and
     * `input(default: 'x', key: 'k')` reads `k`. `string()`/`str()` also take
     * Laravel 13.40's `$strict`, which only swaps a non-scalar value for the
     * default, so it never affects the escape (`string('age', strict: true)`).
     * A spread or an unknown name may supply any parameter, so it declines.
     *
     * @internal shared only with {@see InlineValidateRulesCollector}.
     *
     * @param list<Arg> $args
     * @param string $method lowercase accessor name
     */
    public static function readsOneKey(array $args, string $method): bool
    {
        $params = $method === 'string' || $method === 'str' ? ['key', 'default', 'strict'] : ['key', 'default'];

        if (isset($args[\count($params)]) || !ArgUtil::byNameOrPosition($args, 0, 'key') instanceof Arg) {
            return false;
        }

        foreach ($args as $arg) {
            if ($arg->unpack || ($arg->name !== null && !\in_array($arg->name->toLowerString(), $params, true))) {
                return false;
            }
        }

        $default = ArgUtil::byNameOrPosition($args, 1, 'default')?->value;

        // No spread and only known names: a missing `$default` was omitted
        if (!$default instanceof \PhpParser\Node\Expr) {
            return true;
        }

        return $default instanceof String_
            || $default instanceof Int_
            || $default instanceof Float_
            || ($default instanceof ConstFetch && \in_array($default->name->toLowerString(), ['null', 'true', 'false'], true));
    }

    /**
     * Magic-property front door (#1016): `$req->email`. Always a source — the
     * provider-supplied type bypasses `__get`, so no stub source fires (#11765)
     * — plus the rule's escape. Ownership gated by
     * {@see FormRequestPropertyHandler::resolveRuleForProperty}.
     */
    private static function fromPropertyFetch(AddRemoveTaintsEvent $event, PropertyFetch $expr): ?ValidatedFieldRead
    {
        if (!FormRequestPropertyHandler::hasAnyFormRequests()) {
            return null;
        }

        if (!$expr->name instanceof Identifier) {
            return null;
        }

        $statementsAnalyzer = $event->getStatementsSource();

        if (!$statementsAnalyzer instanceof StatementsAnalyzer) {
            return null;
        }

        $callerType = $statementsAnalyzer->node_data->getType($expr->var);

        if (!$callerType instanceof Union) {
            return null;
        }

        $propertyName = $expr->name->name;

        foreach ($callerType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject) {
                continue;
            }

            // Cheap exact-class check against the FormRequest registry. For a
            // non-FormRequest caller (the common case under taint analysis)
            // this short-circuits before `resolveRuleForProperty` walks storage.
            if (!FormRequestPropertyHandler::isFormRequest($atomic->value)) {
                continue;
            }

            $rule = FormRequestPropertyHandler::resolveRuleForProperty($atomic->value, $propertyName);

            if ($rule instanceof ResolvedRule) {
                return new ValidatedFieldRead(ValidationRuleAnalyzer::allInputTaints(), $rule->removedTaints);
            }
        }

        return null;
    }

    /**
     * Inline-validate variable front door (#834 / #840): a local bound to a
     * tracked accessor read. Escape-only — the accessor already sourced it.
     */
    private static function fromInlineVariable(AddRemoveTaintsEvent $event, string $variableName): ?ValidatedFieldRead
    {
        // Fires for every bare Variable under taint analysis; most projects
        // have far more variable reads than cached bindings, so bail cheap.
        if (!InlineValidateRulesCollector::hasAnyVariableBindings()) {
            return null;
        }

        $functionId = InlineValidateRulesCollector::getFunctionLikeId($event->getStatementsSource());

        if ($functionId === null) {
            return null;
        }

        $removed = InlineValidateRulesCollector::getEscapeForVariable($functionId, $variableName) ?? [];

        if ($removed === []) {
            return null;
        }

        return new ValidatedFieldRead([], $removed);
    }

    /**
     * Look up inline-validate rules populated by
     * {@see InlineValidateRulesCollector} for this accessor call site.
     *
     * @return array<string, ResolvedRule>|null
     */
    private static function lookupInlineValidateRules(AddRemoveTaintsEvent $event, MethodCall $expr): ?array
    {
        if (!$expr->var instanceof Variable || !\is_string($expr->var->name)) {
            return null;
        }

        // Cache lookup first — null for accessor calls in functions that never
        // ran validate(), skipping the classExtends walk below.
        $functionId = InlineValidateRulesCollector::getFunctionLikeId($event->getStatementsSource());

        if ($functionId === null) {
            return null;
        }

        $rules = InlineValidateRulesCollector::getRulesForVariable($functionId, $expr->var->name);

        if ($rules === null) {
            return null;
        }

        // Defence-in-depth on a cache hit: guard against an unrelated scope
        // reusing the same variable name with a non-Request type.
        if (self::resolveCallerClass($event, \Illuminate\Http\Request::class) === null) {
            return null;
        }

        return $rules;
    }

    /**
     * FormRequest class from a `ValidatedInput<FormRequest>` caller, populated
     * when `safe()` returns `ValidatedInput<static>`.
     *
     * @return class-string|null
     *
     * Not mutation-free on Psalm 6: `NodeDataProvider::getType()` is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function extractFormRequestFromValidatedInput(AddRemoveTaintsEvent $event): ?string
    {
        $expr = $event->getExpr();

        if (!$expr instanceof MethodCall) {
            return null;
        }

        $statementsAnalyzer = $event->getStatementsSource();

        if (!$statementsAnalyzer instanceof StatementsAnalyzer) {
            return null;
        }

        $callerType = $statementsAnalyzer->node_data->getType($expr->var);

        if (!$callerType instanceof Union) {
            return null;
        }

        $codebase = $event->getCodebase();

        foreach ($callerType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TGenericObject) {
                continue;
            }

            if ($atomic->value !== \Illuminate\Support\ValidatedInput::class) {
                continue;
            }

            if (!isset($atomic->type_params[0])) {
                continue;
            }

            foreach ($atomic->type_params[0]->getAtomicTypes() as $paramAtomic) {
                if (!$paramAtomic instanceof TNamedObject) {
                    continue;
                }

                /** @var class-string $className */
                $className = $paramAtomic->value;

                try {
                    if (
                        $className === \Illuminate\Foundation\Http\FormRequest::class
                        || $codebase->classExtends($className, \Illuminate\Foundation\Http\FormRequest::class)
                    ) {
                        return $className;
                    }
                } catch (\Psalm\Exception\UnpopulatedClasslikeException|\InvalidArgumentException) {
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * Resolve a class from the method call's caller type that matches or
     * extends the given base class.
     *
     * @param class-string $baseClass
     *
     * @return class-string|null
     *
     * Not mutation-free on Psalm 6: `Codebase::classExtends()` is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function resolveCallerClass(AddRemoveTaintsEvent $event, string $baseClass): ?string
    {
        $expr = $event->getExpr();

        if (!$expr instanceof MethodCall) {
            return null;
        }

        return ValidationCallerResolver::resolveCallerClass(
            $expr,
            $event->getStatementsSource(),
            $event->getCodebase(),
            $baseClass,
        );
    }
}
