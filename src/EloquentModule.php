<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin;

use Psalm\LaravelPlugin\Config\PluginConfig;
use Psalm\Plugin\RegistrationInterface;

/**
 * Handlers of `illuminate/database`. All of them can be registered without a booted application.
 *
 * Two also cover other Laravel components, which they only name: `RedeclaredClassSealHandler` and
 * `IndirectMethodReferenceHandler`. They stay between the model handlers because all of these share
 * `AfterCodebasePopulated`, so moving them out would change the order of that hook.
 *
 * Two methods because Psalm calls handlers in registration order: {@see Plugin::registerHandlers()} registers
 * application handlers between them.
 *
 * @internal
 */
final class EloquentModule
{
    public static function registerTypes(RegistrationInterface $registration, PluginConfig $pluginConfig): void
    {
        // Model property handlers are registered dynamically by ModelRegistrationHandler
        // after Psalm populates its codebase (AfterCodebasePopulated event).
        require_once __DIR__ . '/Handlers/Eloquent/CastContractUserDefinedHandler.php';
        require_once __DIR__ . '/Handlers/Magic/RedeclaredClassSealHandler.php';
        require_once __DIR__ . '/Handlers/Magic/FluentDescendantUnsealHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRegistrationHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/CustomCollectionHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationshipPropertyHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelFactoryTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelFactoryMethodTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryCountTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryUserMethodCountProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryRelationMethodProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryModelBindingHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyAccessorHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelAttributeSubsetHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelOriginalAttributeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelToArrayShapeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderNativeStaticReturnTypeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderFluentReturnHandler.php';
        // ModelPropertyHandler is loaded unconditionally because BuilderAggregateHandler
        // calls ModelPropertyHandler::resolveColumnType() to narrow aggregate returns
        // even when migrations are disabled (the @property branch still applies).
        // Schema population (ModelRegistrationHandler::enableMigrations) stays gated.
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyHandler.php';
        if ($pluginConfig->shouldUseMigrations()) {
            Handlers\Eloquent\ModelRegistrationHandler::enableMigrations();
        }

        $registration->registerHooksFromClass(Handlers\Eloquent\CastContractUserDefinedHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\RedeclaredClassSealHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\FluentDescendantUnsealHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelRegistrationHandler::class);
        // Laravel's container and Eloquent relationship dispatch are invisible to Psalm's syntax
        // walker. Reference collection is only useful for dead-code reporting; collect_references is also enabled
        // by unused-variable-only mode. Do not skip it for partial runs too: they persist the
        // reference graph, so a later run could report a false UnusedMethod.
        if (!($registration instanceof \Psalm\PluginRegistrationSocket)
            || $registration->codebase->find_unused_code !== null
        ) {
            require_once __DIR__ . '/Handlers/References/IndirectMethodReferenceHandler.php';
            $registration->registerHooksFromClass(Handlers\References\IndirectMethodReferenceHandler::class);
        }

        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderNativeStaticReturnTypeHandler::class);
        // Types `Model::freshTimestamp()` (`Date::now()` at runtime) as the app's configured date class.
        require_once __DIR__ . '/Handlers/Eloquent/FreshTimestampHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\FreshTimestampHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderFluentReturnHandler::class);
        // Types the closure-literal callback of whereHas()/has()/withWhereHas()/whereHasMorph()/... per call site.
        require_once __DIR__ . '/Handlers/Eloquent/RelationCallbackParamsHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\RelationCallbackParamsHandler::class);
        // Adds `withPivot()` columns to the BelongsToMany / MorphToMany pivot slot (#1944).
        require_once __DIR__ . '/Handlers/Eloquent/Support/PivotColumnResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/BelongsToManyWithPivotHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BelongsToManyWithPivotHandler::class);
        // Strips the `sql` taint from a where-family `$column` argument when it is a keyed-MAP
        // (`where(['col' => $v])` binds each value — #734/#733 false positive), scoped to the exact
        // argument nodes recorded by its Before-expression hook. See the handler docblock.
        require_once __DIR__ . '/Handlers/Eloquent/WhereColumnTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\WhereColumnTaintHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelFactoryMethodTypeProvider::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryCountTypeProvider::class);
        // Injects `@extends Factory<TModel>` on bare factory subclasses that follow Laravel's
        // naming convention but omit the docblock — binds TModel so create()/make() resolve the
        // concrete model (and silences the `MissingTemplateParam` for the omitted TModel). See #780.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryModelBindingHandler::class);
        // Registers the user-method count provider on every class the binding handler synthesized a `TCount` for,
        // so it MUST be registered after it: AfterCodebasePopulated handlers run in registration order.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryUserMethodCountProvider::class);
        // Serves `has{Relation}()` / `for{Relation}()` (Factory::__call) on `Factory` and, per class, on every
        // user factory subclass (providers dispatch on the receiver's exact class). See #2215.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryRelationMethodProvider::class);

        // Magic method forwarding: Relation -> Builder (decorated forwarding).
        // Must be registered BEFORE BuilderScopeHandler, BuilderPluckHandler, and
        // CustomCollectionHandler — the handler returns null for non-Relation callers
        // (fast O(1) check), so downstream handlers fire unaffected.
        require_once __DIR__ . '/Handlers/Eloquent/Support/DynamicWhereResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/ResolvedForwardedMethod.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/RelatedBuilderMethodResolver.php';
        require_once __DIR__ . '/Handlers/Magic/ForwardingRule.php';
        require_once __DIR__ . '/Handlers/Magic/ReturnTypeResolver.php';
        require_once __DIR__ . '/Handlers/Magic/MethodForwardingHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelMethodHandler.php';
        Handlers\Eloquent\ModelMethodHandler::init();
        require_once __DIR__ . '/Handlers/Eloquent/ModelBuilderMixinHandler.php';
        Handlers\Magic\MethodForwardingHandler::init(new Handlers\Magic\ForwardingRule(
            sourceClass: \Illuminate\Database\Eloquent\Relations\Relation::class,
            searchClasses: [
                \Illuminate\Database\Eloquent\Builder::class,
                \Illuminate\Database\Query\Builder::class,
            ],
            selfReturnIndicators: [\Illuminate\Database\Eloquent\Builder::class],
            // Relation subclasses (concrete + abstract bases, since Psalm hook lookup
            // is exact-class). MorphPivot is in the Relations namespace but extends
            // Model (not Relation) — intentionally excluded.
            additionalSourceClasses: [
                \Illuminate\Database\Eloquent\Relations\BelongsTo::class,
                \Illuminate\Database\Eloquent\Relations\BelongsToMany::class,
                \Illuminate\Database\Eloquent\Relations\HasMany::class,
                \Illuminate\Database\Eloquent\Relations\HasManyThrough::class,
                \Illuminate\Database\Eloquent\Relations\HasOne::class,
                \Illuminate\Database\Eloquent\Relations\HasOneOrMany::class,
                \Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough::class,
                \Illuminate\Database\Eloquent\Relations\HasOneThrough::class,
                \Illuminate\Database\Eloquent\Relations\MorphMany::class,
                \Illuminate\Database\Eloquent\Relations\MorphOne::class,
                \Illuminate\Database\Eloquent\Relations\MorphOneOrMany::class,
                \Illuminate\Database\Eloquent\Relations\MorphTo::class,
                \Illuminate\Database\Eloquent\Relations\MorphToMany::class,
            ],
            interceptMixin: true,
        ));
        if ($pluginConfig->resolveDynamicWhereClauses) {
            Handlers\Eloquent\Support\DynamicWhereResolver::enable();
        }

        // Eloquent's Model -> Builder @mixin host correction is intentionally separate
        // from the rule-driven forwarding handler. If another forwarding domain needs
        // the same hook, this could become an optional ForwardingRule callback instead.
        Handlers\Eloquent\ModelBuilderMixinHandler::init();
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelBuilderMixinHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\MethodForwardingHandler::class);

        $registration->registerHooksFromClass(Handlers\Eloquent\ModelMethodHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/Support/ModelPropertyResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderScopeHandler.php';
        Handlers\Eloquent\BuilderScopeHandler::init();
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderScopeHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderPluckHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderPluckHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderValueHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderValueHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderAggregateHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderAggregateHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/ModelAttributeTaintSourceHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelAttributeTaintSourceHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/ModelAggregateLoadHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelAggregateLoadHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\CustomCollectionHandler::class);
    }

    /** Handlers that only report or drop issues. Some read what {@see self::registerTypes()} sets up: call it first. */
    public static function registerRules(RegistrationInterface $registration, PluginConfig $pluginConfig): void
    {
        require_once __DIR__ . '/Handlers/Rules/ModelMakeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\ModelMakeHandler::class);

        // Flags unknown attribute keys passed to mass-assignment methods (create/forceCreate/fill/
        // forceFill/update) — the #699 typo case. It is always registered and self-silences on any
        // model whose column schema is unknown (migrations disabled), so it never floods.
        require_once __DIR__ . '/Handlers/Rules/UnknownModelAttributeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UnknownModelAttributeHandler::class);

        require_once __DIR__ . '/Handlers/Rules/UndefinedBuilderMethodHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UndefinedBuilderMethodHandler::class);

        // RelationResolver depends on RelationMethodParser. Load both collaborators and the handler
        // before registration: registerHooksFromClass() requires the handler to be preloaded.
        require_once __DIR__ . '/Handlers/Eloquent/RelationMethodParser.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/RelationResolver.php';
        require_once __DIR__ . '/Handlers/Rules/UndefinedModelRelationHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UndefinedModelRelationHandler::class);

        // Opt-in: forbid Laravel's __callStatic/__call magic forwarding on models and require
        // the explicit Model::query()->... entry point. Off by default — the forwarding is
        // idiomatic Laravel, so this only registers when the user asks for it.
        if ($pluginConfig->reportImplicitQueryBuilderCalls) {
            require_once __DIR__ . '/Handlers/Rules/ImplicitQueryBuilderCallHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\ImplicitQueryBuilderCallHandler::class);
        }

        // Flag `public` Eloquent scopes / legacy accessors (Laravel's convention is `protected` — they
        // are dispatched indirectly, never called by name). Enabled by default; silence per project via
        // the issueHandlers config (PublicModelScope / PublicModelAccessor).
        require_once __DIR__ . '/Handlers/Rules/PublicScopeAccessorVisibilityHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\PublicScopeAccessorVisibilityHandler::class);

        // Flag an Eloquent `$appends` entry with no backing accessor / class cast (#694) — a runtime
        // BadMethodCallException on toArray()/toJson(). Reads ModelMetadataRegistry, so it MUST be
        // registered AFTER ModelRegistrationHandler (warm-up); AfterCodebasePopulated handlers run in
        // registration order. Enabled by default; silence via the issueHandlers config.
        require_once __DIR__ . '/Handlers/Rules/UnresolvableAppendedModelAttributeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UnresolvableAppendedModelAttributeHandler::class);

        require_once __DIR__ . '/Handlers/Collections/NestedEloquentCollectionBoundHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\NestedEloquentCollectionBoundHandler::class);

        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationMissingTypeArgumentsHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelRelationMissingTypeArgumentsHandler::class);
    }
}
