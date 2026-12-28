<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Magic;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node\Expr\MethodCall;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Handlers\Eloquent\BuilderScopeHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelMethodHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\DynamicWhereResolver;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\RelatedBuilderMethodResolver;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ResolvedForwardedMethod;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Internal\GenericReceiver;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodParamsProviderInterface;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Intercepts method calls on classes that forward to other classes via @mixin or __call,
 * and preserves the caller's generic type for fluent (self-returning) methods.
 *
 * Two resolution paths:
 * - Path 2 (receiver): Psalm 7 asks the provider of the receiver class (HasOne, BelongsTo, ...)
 *   first, for a method found via @mixin (real or `@method`) and for one that falls to __call.
 *   The handler resolves via the search classes.
 * - Path 1 (Mixin interception): when Path 2 declines for a REAL method found via @mixin
 *   (e.g., HasOne -> @mixin Builder -> Builder::where), Psalm asks Builder's provider; the
 *   handler detects the original caller was a Relation and returns the Relation's generic type.
 *   A mixin's `@method` (a macro) never gets here: Psalm then types the pseudo-method.
 *
 * Also implements MethodParamsProvider for Path 2 methods (QueryBuilder-only methods
 * like orderBy, limit, groupBy) so Psalm can check arguments.
 *
 * Also resolves Laravel's dynamic where{Column} magic methods on relation chains
 * (e.g., $user->posts()->whereTitle('foo')) when resolveDynamicWhereClauses is enabled (default: true).
 * Column names are validated against the model's declared @property annotations;
 * unmatched columns fall through to mixed without an error. The dynamic-where helpers
 * (validation, segment splitting) live in
 * {@see \Psalm\LaravelPlugin\Handlers\Eloquent\Support\DynamicWhereResolver}; this handler invokes them on the
 * relation-chain path while {@see \Psalm\LaravelPlugin\Handlers\Eloquent\ModelMethodHandler}
 * uses the same util for direct Model static/instance calls (issue #1000).
 * Disable via <resolveDynamicWhereClauses value="false" /> in psalm.xml.
 *
 * Also resolves model scope methods called on relation chains
 * (e.g., $user->posts()->published()->get() where Post::scopePublished() exists).
 * Both legacy scope{Name}() methods and modern #[Scope] attribute methods are supported.
 *
 * Also types Relation, Eloquent Builder and Query\Builder macros called on relation chains, at the
 * positions Laravel looks for them (see resolveMacroOnRelation()).
 */
final class MethodForwardingHandler implements MethodReturnTypeProviderInterface, MethodParamsProviderInterface
{
    private static ?ForwardingRule $rule = null;

    /** @var array<lowercase-string, bool> Indexed source classes for O(1) lookup */
    private static array $sourceClassIndex = [];

    /** @var array<lowercase-string, bool> Indexed search classes for O(1) lookup in mixin interception */
    private static array $searchClassIndex = [];

    /**
     * Cache: "lowercase-relation-class::method" → related model class.
     *
     * Populated by resolveScopeOnRelation() when a scope is confirmed on the related model.
     * Consulted by getMethodParams() so Psalm can validate call arguments without crashing
     * on the missing HasMany::electric method storage.
     *
     * When the same method name is a scope on different related models via the same relation
     * class (e.g. HasMany<Vehicle>::electric and HasMany<Report>::electric), the last write
     * wins. In practice, scope methods with the same name have the same param structure,
     * so this is harmless.
     *
     * @var array<string, class-string<\Illuminate\Database\Eloquent\Model>>
     */
    private static array $scopeParamsCache = [];

    /**
     * Direct Relation::__call signature hand-off. The return-type provider resolves a
     * custom-builder or trait method immediately before Psalm asks this params provider
     * to validate the same call. Entries are consumed once to prevent cross-call leakage.
     * null is a macro: Psalm checks the call against the macro's own pseudo-method. A null
     * entry for a name Psalm resolves as a real mixin method is never consumed (Psalm checks
     * those arguments through the mixin's own params); harmless, as null only defers to Psalm.
     *
     * @var array<string, list<FunctionLikeParameter>|null>
     */
    private static array $pendingBuilderMethodParams = [];

    /**
     * Reset all static state. Called once per Plugin::__construct in production, plus
     * by test fixtures that re-bootstrap the handler. Every cache MUST be cleared so
     * leftover entries from a previous run can't leak across boundaries.
     *
     * The DynamicWhereResolver enable flag is also cleared by the reset; Plugin
     * re-applies it from XML config after init() returns, so a true→false config flip
     * across re-bootstraps takes effect instead of inheriting the previous state.
     */
    public static function init(ForwardingRule $rule): void
    {
        self::$rule = $rule;
        self::$sourceClassIndex = [];
        self::$searchClassIndex = [];
        self::$scopeParamsCache = [];
        self::$pendingBuilderMethodParams = [];
        RelatedBuilderMethodResolver::reset();
        DynamicWhereResolver::reset();

        foreach ($rule->allSourceClasses() as $class) {
            self::$sourceClassIndex[\strtolower($class)] = true;
        }

        foreach ($rule->searchClasses as $class) {
            self::$searchClassIndex[\strtolower($class)] = true;
        }

        ReturnTypeResolver::initForRule($rule);
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        if (!self::$rule instanceof \Psalm\LaravelPlugin\Handlers\Magic\ForwardingRule) {
            return [];
        }

        $classes = self::$rule->allSourceClasses();

        if (self::$rule->interceptMixin) {
            $classes = \array_merge($classes, self::$rule->searchClasses);
        }

        /** @var list<string> */
        return \array_values(\array_unique($classes));
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $rule = self::$rule;

        if (!$rule instanceof \Psalm\LaravelPlugin\Handlers\Magic\ForwardingRule) {
            return null;
        }

        $source = $event->getSource();

        if (!$source instanceof StatementsAnalyzer) {
            return null;
        }

        $fqClassName = $event->getFqClasslikeName();
        $methodName = $event->getMethodNameLowercase();
        $codebase = $source->getCodebase();

        // PATH 1: Mixin interception (fqClassName is Builder or QueryBuilder).
        // Must run first — see spec "Path ordering" section for rationale.
        $mixinResult = self::handleMixinInterception($source, $event, $fqClassName, $methodName, $codebase);

        if ($mixinResult instanceof \Psalm\Type\Union) {
            return $mixinResult;
        }

        // Skip methods already in declaring_method_ids on the source class.
        // These have stub return types (@return $this) that Psalm resolves correctly.
        // Only needed for Path 2 (source class calls, not mixin target calls).
        if (self::isInDeclaringMethodIds($codebase, $fqClassName, $methodName)) {
            return null;
        }

        // PATH 2: Direct __call (fqClassName is HasOne, BelongsTo, etc.)
        $fqClassNameLower = \strtolower($fqClassName);

        if (!isset(self::$sourceClassIndex[$fqClassNameLower])) {
            return null;
        }

        // The receiver atomic, not the event's template params, carries a `*` marker: rebuilding the
        // relation from a bare param list would turn `HasMany<*, X>` into `HasMany<Bound, X>`. It also
        // supplies the params when the event has none (Path 2 `__call` dispatch does not always pass them).
        $receiver = GenericReceiver::of($event, $fqClassName);
        $templateParams = $event->getTemplateTypeParameters() ?? $receiver?->type_params;

        $relationAtomic = $templateParams !== null
            ? GenericReceiver::rebuild($receiver, $fqClassName, $templateParams)
            : null;

        // Relation::__call() runs a Relation macro before it forwards anything to the builder.
        $macro = self::macroCalled(Relation::class, $event, $methodName);

        if ($macro instanceof MacroDefinition) {
            return self::resolveMacroOnRelation($codebase, $macro, $receiver);
        }

        // A real method introduced by the related model's custom builder wins over
        // Builder::__call and Query Builder forwarding, matching PHP dispatch.
        if ($relationAtomic instanceof TGenericObject) {
            $customBuilderResult = self::resolveDeclaredBuilderMethodOnRelation(
                $source,
                $event,
                $codebase,
                $methodName,
                $relationAtomic,
                true,
            );

            if ($customBuilderResult instanceof Union) {
                return $customBuilderResult;
            }
        }

        $resolved = ReturnTypeResolver::resolve($relationAtomic, $codebase, $methodName);

        if ($resolved instanceof \Psalm\Type\Union) {
            return $resolved;
        }

        // Trait-provided fluent methods are runtime builder macros. Real Builder methods
        // above retain precedence; scopes remain the next fallback below.
        if ($relationAtomic instanceof TGenericObject) {
            $traitBuilderResult = self::resolveTraitBuilderMethodOnRelation(
                $codebase,
                $methodName,
                $relationAtomic,
                true,
            );

            if ($traitBuilderResult instanceof Union) {
                return $traitBuilderResult;
            }
        }

        // Eloquent\Builder::__call() runs a global macro after a local one and before a scope.
        $macro = self::macroCalled(Builder::class, $event, $methodName);

        if ($macro instanceof MacroDefinition && self::relatedModelIsKnown($codebase, $relationAtomic)) {
            return self::resolveMacroOnRelation($codebase, $macro, $receiver);
        }

        // Scope method fallback for Path 2: check if the method is a scope on the related model.
        // Handles $relation->published() where the related model has scopePublished() or #[Scope] published().
        $scopeResult = self::resolveScopeOnRelation($codebase, $methodName, $relationAtomic);

        if ($scopeResult instanceof Union) {
            return $scopeResult;
        }

        // Query\Builder::__call() runs a macro before a dynamic where. A real Eloquent\Builder method, fluent or
        // not, is called by PHP before Eloquent\Builder::__call() can forward anything.
        $macro = self::macroCalled(QueryBuilder::class, $event, $methodName);

        if (
            $macro instanceof MacroDefinition
            && self::relatedModelIsKnown($codebase, $relationAtomic)
            && !self::isInDeclaringMethodIds($codebase, Builder::class, $methodName)
        ) {
            return self::resolveMacroOnRelation($codebase, $macro, $receiver);
        }

        // Dynamic where{Column} fallback for Path 2 (opt-in).
        // This handles the case where the method arrives via __call rather than @mixin.
        if (
            DynamicWhereResolver::isEnabled()
            && $relationAtomic instanceof TGenericObject
            && DynamicWhereResolver::isDynamicWhereMethod($methodName)
        ) {
            return self::resolveDynamicWhereOnRelation($event, $codebase, $methodName, $relationAtomic);
        }

        return null;
    }

    /**
     * Provide parameter types for methods resolved via __call on source classes.
     *
     * Only fires for Path 2 (QueryBuilder-only methods like orderBy, limit, groupBy).
     * Mixin-resolved methods (Path 1) already have params from the target class.
     *
     * Dynamic where{Column} calls get a permissive variadic-mixed signature, so Psalm still
     * confirms the call exists without spurious TooManyArguments.
     *
     * @return list<FunctionLikeParameter>|null
     */
    #[\Override]
    public static function getMethodParams(MethodParamsProviderEvent $event): ?array
    {
        if (!self::$rule instanceof \Psalm\LaravelPlugin\Handlers\Magic\ForwardingRule) {
            return null;
        }

        $fqClassName = $event->getFqClasslikeName();

        $fqClassNameLower = \strtolower($fqClassName);

        if (!isset(self::$sourceClassIndex[$fqClassNameLower])) {
            return null;
        }

        $statementsSource = $event->getStatementsSource();

        if (!$statementsSource instanceof StatementsAnalyzer) {
            return null;
        }

        $methodName = $event->getMethodNameLowercase();
        $codebase = $statementsSource->getCodebase();

        // Don't override params for methods declared on the source class (stubs)
        if (self::isInDeclaringMethodIds($codebase, $fqClassName, $methodName)) {
            return null;
        }

        // A direct custom-builder/trait signature resolved by the return provider takes
        // precedence over base Builder params (important for a custom override of a magic
        // Query Builder method). Consume once so another call cannot inherit this signature.
        $builderMethodKey = \strtolower($fqClassName) . '::' . $methodName;
        if (\array_key_exists($builderMethodKey, self::$pendingBuilderMethodParams)) {
            $parameters = self::$pendingBuilderMethodParams[$builderMethodKey];
            unset(self::$pendingBuilderMethodParams[$builderMethodKey]);

            return $parameters;
        }

        // Find method on search classes, return its params
        foreach (self::$rule->searchClasses as $targetClass) {
            try {
                $classStorage = $codebase->classlike_storage_provider->get(\strtolower($targetClass));
            } catch (\InvalidArgumentException) {
                continue;
            }

            $declaringId = $classStorage->declaring_method_ids[$methodName] ?? null;

            if ($declaringId !== null) {
                try {
                    return ModelMethodHandler::getParamsWithVariadicFlag($codebase, $declaringId);
                } catch (\InvalidArgumentException|\UnexpectedValueException) {
                    continue;
                }
            }
        }

        // Scope method on relation chain: return scope params to avoid an UnexpectedValueException
        // crash in Psalm when checkMethodArgs tries to look up params for HasMany::scopeName.
        // The model class is resolved from the cache populated by resolveScopeOnRelation().
        $scopeKey = \strtolower($fqClassName) . '::' . $methodName;

        if (isset(self::$scopeParamsCache[$scopeKey])) {
            // Use the scope's actual params when available; fall back to a permissive variadic
            // signature (same as the dynamic-where fallback) rather than returning [] (zero params),
            // which would emit misleading TooManyArguments for scopes that accept arguments.
            return (
                BuilderScopeHandler::getScopeParams(
                    $codebase,
                    self::$scopeParamsCache[$scopeKey],
                    $methodName,
                ) ?? DynamicWhereResolver::variadicMixedParams()
            );
        }

        // Dynamic where{Column}: existence is confirmed by Relation's __call; these params only
        // govern arity. Variadic mixed, so whereFirstNameAndLastName($a, $b) raises no TooManyArguments.
        if (DynamicWhereResolver::isEnabled() && DynamicWhereResolver::isDynamicWhereMethod($methodName)) {
            return DynamicWhereResolver::variadicMixedParams();
        }

        return null;
    }

    /**
     * Intercept method calls that Psalm resolved via @mixin on a source class.
     *
     * When $relation->where() is called on HasOne<Phone, User>, Psalm resolves
     * where() via @mixin Builder<Phone> and fires the provider for Builder.
     * This method detects the original caller (HasOne) from the node type provider
     * and returns the Relation's generic type instead of Builder's.
     *
     * @param lowercase-string $methodName
     */
    private static function handleMixinInterception(
        StatementsAnalyzer $source,
        MethodReturnTypeProviderEvent $event,
        string $mixinTargetClass,
        string $methodName,
        Codebase $codebase,
    ): ?Union {
        $rule = self::$rule;

        if (!$rule instanceof \Psalm\LaravelPlugin\Handlers\Magic\ForwardingRule || !$rule->interceptMixin) {
            return null;
        }

        $stmt = $event->getStmt();
        $callerType = $stmt instanceof MethodCall ? $source->getNodeTypeProvider()->getType($stmt->var) : null;

        if (!$stmt instanceof MethodCall) {
            return null;
        }

        // Get the ORIGINAL caller's type from the node type provider.
        // $stmt->var type is set BEFORE mixin resolution
        // (confirmed in MethodCallAnalyzer.php lines 67-69).
        if (!$callerType instanceof \Psalm\Type\Union) {
            return null;
        }

        $mixinTargetLower = \strtolower($mixinTargetClass);

        foreach ($callerType->getAtomicTypes() as $atomicType) {
            if (!$atomicType instanceof TGenericObject) {
                continue;
            }

            // Is this caller a registered source class?
            $callerClassLower = \strtolower($atomicType->value);

            if (!isset(self::$sourceClassIndex[$callerClassLower])) {
                continue;
            }

            // Is the mixin target one of our search classes?
            if (!isset(self::$searchClassIndex[$mixinTargetLower])) {
                continue;
            }

            $relation = GenericReceiver::rebuild($atomicType, $atomicType->value, $atomicType->type_params);

            // The Relation's @mixin only exposes the base Builder surface. Look through
            // the related model first so a declared custom-builder override follows PHP's
            // real method dispatch and so custom-only methods do not collapse to mixed.
            $customBuilderResult = self::resolveDeclaredBuilderMethodOnRelation(
                $source,
                $event,
                $codebase,
                $methodName,
                $atomicType,
                false,
            );

            if ($customBuilderResult instanceof Union) {
                return $customBuilderResult;
            }

            // Try declared fluent-method resolution first (e.g. where(), orderBy()).
            $resolved = ReturnTypeResolver::resolve($relation, $codebase, $methodName);

            if ($resolved instanceof \Psalm\Type\Union) {
                return $resolved;
            }

            $traitBuilderResult = self::resolveTraitBuilderMethodOnRelation(
                $codebase,
                $methodName,
                $atomicType,
                false,
            );

            if ($traitBuilderResult instanceof Union) {
                return $traitBuilderResult;
            }

            // Scope method fallback: check if the method is a scope on the related model.
            // Handles $relation->published() where Post::scopePublished() or #[Scope] published() exists.
            // TRelatedModel is always the first template parameter on Relation subclasses.
            $scopeResult = self::resolveScopeOnRelation($codebase, $methodName, $relation);

            if ($scopeResult instanceof Union) {
                return $scopeResult;
            }

            // Dynamic where{Column} fallback (opt-in): preserve the Relation's generic type
            // when the method is a valid dynamic where for the related model's column.
            // Pre-check the pattern here (mirrors Path 2 guard) to avoid entering the function
            // for non-where* methods (orderBy, limit, etc.) when dynamic where is enabled.
            if (DynamicWhereResolver::isEnabled() && DynamicWhereResolver::isDynamicWhereMethod($methodName)) {
                return self::resolveDynamicWhereOnRelation($event, $codebase, $methodName, $relation);
            }

            // First matching source class found but method is non-fluent — let Psalm resolve.
            return null;
        }

        return null;
    }

    /**
     * The receiver relation for a macro called through it, or null to leave the macro's declared type to Psalm.
     *
     * A bound macro that declares to return just the object it runs on returns the relation it is called through;
     * a `Query\Builder` macro always does.
     * - Query\Builder macro: Eloquent\Builder::__call() discards what it returns and returns itself, which
     *   Relation::__call() swaps for the relation.
     * - Eloquent Builder macro declared `static` or a `Builder`: the builder the relation swaps for itself.
     * - Relation macro declared `static` or a relation class the receiver is an instance of: it runs on the
     *   relation, and Relation::__call() returns its result as is, so a declared `Builder` stays a builder.
     * - Bound: Laravel binds `$this` only for a non-static Closure ({@see MacroDefinition::$bound}). A static
     *   closure, an array callable or an invokable object cannot return the object it is called on.
     *
     * Caveat: static analysis cannot express object identity. A macro declared to return its host that returns
     * ANOTHER object of that class (`$this->getModel()->newQuery()`, `clone $this`) is typed as the relation too,
     * the approximation {@see decorateBuilderReturn()} makes for custom builder methods
     * (RelationMacroNewBuilderKnownLimitation.phpt).
     *
     * Caveat: the Builder macro lookup sits after the real Builder and Query\Builder methods and the model-trait
     * builder methods, so a Builder macro named like a fluent Builder or Query\Builder method keeps that method's
     * answer (the relation), whatever the macro declares. At runtime the global macro runs first.
     *
     * Caveat: a Relation macro runs first at runtime, so an untyped one named like a fluent Builder method is
     * `mixed` (Psalm's view of the macro), where the real method alone gave the relation.
     *
     * Caveat: a `Query\Builder` macro declared `never` keeps `never`, also through `MorphTo`, which returns itself
     * when the macro throws a `BadMethodCallException`.
     *
     * The answer is the receiver atomic itself (intersections, `*` markers and pivot shapes kept), never the
     * declared type: a provider answer skips Psalm's type expansion, so a declared union (`?Builder`) is left to
     * Psalm. A template receiver declines.
     *
     * Dead ends: rewriting the macro's stored return to `static` (Psalm asks this provider before the pseudo-method,
     * and may bind `static` to the mixin), and looking a Builder macro up before the real methods (an untyped
     * `whereLike`-style macro turns from the relation into `mixed`).
     */
    private static function resolveMacroOnRelation(
        Codebase $codebase,
        MacroDefinition $macro,
        ?TGenericObject $relation,
    ): ?Union {
        if (!$relation instanceof TGenericObject || !self::macroReturnsReceiver($codebase, $macro, $relation->value)) {
            return null;
        }

        self::$pendingBuilderMethodParams[\strtolower($relation->value) . '::' . $macro->methodName] = null;

        return new Union([$relation]);
    }

    /**
     * @psalm-capabilities read-props
     */
    private static function macroReturnsReceiver(Codebase $codebase, MacroDefinition $macro, string $relationClass): bool
    {
        // A `never` macro throws, and forwardCallTo() rethrows anything but an undefined-method error.
        if ($macro->declaringClass === QueryBuilder::class) {
            return !$macro->returnType->isNever();
        }

        if (!$macro->bound || !$macro->returnType->isSingleAtomic()) {
            return false;
        }

        $declared = $macro->returnType->getSingleAtomic();

        if (!$declared instanceof TNamedObject) {
            return false;
        }

        if (ReturnTypeResolver::isSelfReference($declared)) {
            return true;
        }

        if ($macro->declaringClass === Builder::class) {
            return self::isEloquentBuilder($codebase, $declared);
        }

        return self::isRelationOf($codebase, $declared, $relationClass);
    }

    /**
     * The macro Laravel runs for the call: its lookup (`isset(static::$macros[$name])`) is case-sensitive, while
     * PHP finds a real method or a scope whatever the case.
     *
     * @param class-string $host
     * @param lowercase-string $methodName
     */
    private static function macroCalled(
        string $host,
        MethodReturnTypeProviderEvent $event,
        string $methodName,
    ): ?MacroDefinition {
        $macro = MacroRegistry::get($host, $methodName);

        if (
            !$macro instanceof MacroDefinition
            || $macro->casedName !== DynamicWhereResolver::originalMethodName($event->getStmt(), $methodName)
        ) {
            return null;
        }

        return $macro;
    }

    /**
     * A related model whose custom builder and scopes are known. Through `HasMany<*, X>` or a relation without
     * type arguments (the `Model` bound) either may hold the name, so which method PHP runs is not established.
     *
     * @psalm-capabilities read-props
     */
    private static function relatedModelIsKnown(Codebase $codebase, ?TGenericObject $relation): bool
    {
        // A union of models: another alternative's custom builder or scopes may hold the name.
        $related = $relation->type_params[0] ?? null;

        if (!$related instanceof Union || !$related->isSingleAtomic()) {
            return false;
        }

        $model = ModelPropertyResolver::extractModelFromUnion($related, $codebase);

        return $model !== null && $model !== Model::class;
    }

    /**
     * The declared class is a relation class the receiver is an instance of.
     *
     * @psalm-capabilities read-props
     */
    private static function isRelationOf(Codebase $codebase, TNamedObject $declared, string $relationClass): bool
    {
        return ClassLineage::isA($codebase, $declared->value, Relation::class)
            && ClassLineage::isA($codebase, $relationClass, $declared->value);
    }

    /**
     * Resolve a real custom-builder method and apply Relation::forwardDecoratedCallTo
     * semantics to its localized return type.
     *
     * Not covered for dead code: a first-class callable `$relation->method(...)` asks no return type provider.
     *
     * @param lowercase-string $methodName
     */
    private static function resolveDeclaredBuilderMethodOnRelation(
        StatementsAnalyzer $source,
        MethodReturnTypeProviderEvent $event,
        Codebase $codebase,
        string $methodName,
        TGenericObject $relationAtomic,
        bool $storeParameters,
    ): ?Union {
        $modelClass = ModelPropertyResolver::extractModelFromUnion($relationAtomic->type_params[0] ?? null, $codebase);
        if ($modelClass === null) {
            return null;
        }

        $resolved = RelatedBuilderMethodResolver::resolveDeclaredMethod(
            $codebase,
            $source,
            $modelClass,
            $methodName,
            $event->getCallArgs(),
        );

        if (!$resolved instanceof ResolvedForwardedMethod) {
            return null;
        }

        // Psalm resolves the call on the relation, so the builder method gets no reference as it does through
        // `query()->method()`. The lookup records that edge; its result is not needed.
        $context = $event->getContext();
        $codebase->methodExists(
            new MethodIdentifier(ModelMethodHandler::getBuilderClassForModel($modelClass), $methodName),
            $context->calling_method_id,
            $codebase->collect_locations ? $event->getCodeLocation() : null,
            $context->collect_initializations ? null : $source,
            $source->getFilePath(),
            false,
            $context->insideUse(),
        );

        if ($storeParameters) {
            self::storePendingBuilderMethodParams($relationAtomic->value, $methodName, $resolved->parameters);
        }

        return self::decorateBuilderReturn($codebase, $resolved->returnType, $relationAtomic);
    }

    /**
     * Resolve a model-trait fluent builder pseudo-method on a relation.
     *
     * @param lowercase-string $methodName
     */
    private static function resolveTraitBuilderMethodOnRelation(
        Codebase $codebase,
        string $methodName,
        TGenericObject $relationAtomic,
        bool $storeParameters,
    ): ?Union {
        $modelClass = ModelPropertyResolver::extractModelFromUnion($relationAtomic->type_params[0] ?? null, $codebase);
        if ($modelClass === null) {
            return null;
        }

        $resolved = RelatedBuilderMethodResolver::resolveTraitMethod($codebase, $modelClass, $methodName);
        if (!$resolved instanceof ResolvedForwardedMethod) {
            return null;
        }

        if ($storeParameters) {
            self::storePendingBuilderMethodParams($relationAtomic->value, $methodName, $resolved->parameters);
        }

        return self::decorateBuilderReturn($codebase, $resolved->returnType, $relationAtomic);
    }

    /**
     * Laravel substitutes the Relation only when the forwarded result is the wrapped
     * builder instance. Static analysis cannot express object identity, so a Builder
     * subtype is the established fluent approximation; every non-builder union branch
     * remains untouched.
     *
     * @psalm-pure
     */
    private static function decorateBuilderReturn(
        Codebase $codebase,
        Union $returnType,
        TGenericObject $relationAtomic,
    ): Union {
        $builder = $returnType->getBuilder();
        $changed = false;

        foreach ($returnType->getAtomicTypes() as $key => $atomicType) {
            if (!$atomicType instanceof TNamedObject || !self::isEloquentBuilder($codebase, $atomicType)) {
                continue;
            }

            $builder->removeType($key);
            $builder->addType($relationAtomic);
            $changed = true;
        }

        return $changed ? $builder->freeze() : $returnType;
    }

    /**
     * Eloquent `Builder` or a subclass: the forwarded result Relation::forwardDecoratedCallTo() may swap for the
     * relation.
     *
     * @psalm-pure
     */
    private static function isEloquentBuilder(Codebase $codebase, TNamedObject $atomicType): bool
    {
        if (\strtolower($atomicType->value) === \strtolower(Builder::class)) {
            return true;
        }

        try {
            return $codebase->classExtendsOrImplements($atomicType->value, Builder::class);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param list<FunctionLikeParameter> $parameters
     */
    private static function storePendingBuilderMethodParams(
        string $relationClass,
        string $methodName,
        array $parameters,
    ): void {
        self::$pendingBuilderMethodParams[\strtolower($relationClass) . '::' . $methodName] = $parameters;
    }

    /**
     * Check if a method is in the class's declaring_method_ids (i.e., declared or inherited,
     * not resolved via __call or @mixin).
     *
     * @psalm-mutation-free
     */
    private static function isInDeclaringMethodIds(Codebase $codebase, string $class, string $method): bool
    {
        try {
            $storage = $codebase->classlike_storage_provider->get(\strtolower($class));

            return isset($storage->declaring_method_ids[$method]);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Attempt to resolve a dynamic where{Column} method call on a relation.
     *
     * Returns the relation's generic type (e.g. HasMany<Post, User>) when every
     * segment of the where suffix corresponds to a declared @property on the related
     * model. Returns null otherwise (falling through to Psalm default).
     *
     * The suffix is split on `(?:And|Or)(?=[A-Z])` (Larastan parity), so multi-segment
     * forms like `whereFirstNameAndLastName($a, $b)` and `whereTitleOrSlug($x)` are
     * recognised. Splitting requires the ORIGINAL camel-cased method name from the
     * AST — Psalm lowercases the method name before invoking providers, which would
     * erase every `And`/`Or` boundary and collapse all multi-segment calls to a
     * single unrecognised token (see issue #927).
     *
     * Each segment is normalised (lowercased, `$` and `_` stripped) and compared
     * against `pseudo_property_get_types`, so:
     *   - whereTitle              → ['Title']                        → @property $title
     *   - whereEmailAddress       → ['EmailAddress']                  → @property $email_address
     *   - whereFirstNameAndLastName → ['FirstName', 'LastName']        → both @property
     *   - whereTitleOrSlug        → ['Title', 'Slug']                  → both @property
     *
     * Arguments stay `mixed` (see {@see DynamicWhereResolver::variadicMixedParams}), so no
     * column type is handed to {@see getMethodParams}.
     *
     * @param TGenericObject $relation the receiver relation, as built by {@see GenericReceiver::rebuild()}
     */
    private static function resolveDynamicWhereOnRelation(
        MethodReturnTypeProviderEvent $event,
        Codebase $codebase,
        string $methodName,
        TGenericObject $relation,
    ): ?Union {
        // Narrow only a single-atomic receiver: `HasMany<A,P>|HasMany<B,P>` would otherwise be
        // validated from whichever alternative comes first.
        $stmt = $event->getStmt();
        $receiverType = $stmt instanceof MethodCall ? $event->getSource()->getNodeTypeProvider()->getType($stmt->var) : null;

        if ($receiverType instanceof Union && !$receiverType->isSingleAtomic()) {
            return null;
        }

        // TRelatedModel is always the first template parameter on Relation subclasses. Every
        // model alternative of a union must accept the suffix.
        $originalMethodName = DynamicWhereResolver::originalMethodName($stmt, $methodName);

        if (!DynamicWhereResolver::relatedModelsAcceptDynamicWhere($codebase, $relation->type_params[0], $originalMethodName)) {
            return null;
        }

        // Every segment matched → method is fluent, return the full Relation type.
        return new Union([$relation]);
    }

    /**
     * Attempt to resolve a scope method call on a relation chain.
     *
     * Returns the relation's generic type (e.g. HasMany<Post, User>) when the method
     * name matches a scope defined on the related model — either a legacy scopeXxx() method
     * (e.g. scopePublished → published()) or a modern #[Scope] attribute method.
     * Returns null otherwise, letting Psalm fall through to its default handling.
     *
     * @param TGenericObject|null $relation the receiver relation, as built by {@see GenericReceiver::rebuild()}
     */
    private static function resolveScopeOnRelation(
        Codebase $codebase,
        string $methodName,
        ?TGenericObject $relation,
    ): ?Union {
        if (!$relation instanceof TGenericObject) {
            return null;
        }

        // TRelatedModel is always the first template parameter on Relation subclasses.
        $modelClass = ModelPropertyResolver::extractModelFromUnion($relation->type_params[0], $codebase);

        if ($modelClass === null) {
            return null;
        }

        if (!BuilderScopeHandler::hasScopeMethod($codebase, $modelClass, $methodName)) {
            return null;
        }

        // Populate params cache so getMethodParams() can provide params without crashing.
        // Keyed by lowercase relation class + method to match the params provider lookup.
        $cacheKey = \strtolower($relation->value) . '::' . $methodName;
        self::$scopeParamsCache[$cacheKey] = $modelClass;

        // Scope exists on the related model → method is fluent: the Relation type is the
        // `?? $this` fallback. On a relation chain Laravel's callScope returns the wrapped
        // query for a null result, and Relation::__call maps that back to $this (the Relation),
        // so a value-returning scope surfaces `declared | Relation` while a void/fluent scope
        // keeps the full Relation type (issue #1053).
        $relationFallback = new Union([$relation]);

        return BuilderScopeHandler::forwardedScopeReturnType($codebase, $modelClass, $methodName, $relationFallback);
    }
}
