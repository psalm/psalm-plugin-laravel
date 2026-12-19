<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Psalm\Codebase;
use Psalm\LaravelPlugin\Handlers\Eloquent\RelationMethodParser;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Shared relation lookups for the relation-name validation rule (`with()`,
 * `load()`, `has()`, `whereHas()`, ...). See {@see \Psalm\LaravelPlugin\Handlers\Rules\UndefinedModelRelationHandler},
 * and for the factory `has{Relation}()` / `for{Relation}()` forwarders.
 *
 * Four distinct questions are answered here:
 *
 *  - {@see relationMethodExists()} — "is there a method with this name at all?".
 *    This is intentionally an *existence* check, not an *is-a-relation* check:
 *    the rule only flags relation names that resolve to nothing (the typo case
 *    the issue targets), and stays silent when a method exists but is not a
 *    relation. That keeps false positives near zero on real apps where relations
 *    can be added in ways static analysis cannot see (runtime macros, packages).
 *
 *  - {@see relatedModel()} — the target model of a relation, used to walk
 *    dot-notation chains (`with('posts.comments')`). Null means "cannot resolve
 *    deeper" (polymorphic `morphTo`, dynamic class-string argument, or no
 *    declared generic), and the caller stops validating the remaining segments.
 *
 *  - {@see resolverRegistered()} — "did the booted app register this name with `Model::resolveRelationUsing()`?".
 *    Such a relation has no method, so existence is read from Laravel's own `$relationResolvers` registry.
 *    {@see resolverRelation()} answers what that closure provably builds, for the property, method, factory and
 *    dotted-path consumers alike.
 *
 *  - {@see isRelationMethod()} — "is this method a relation?", type-aware. The
 *    factory forwarders need it because their answer silences an issue Psalm
 *    reports: an existing non-relation method throws at runtime there.
 *
 * This is a separate predicate from {@see \Psalm\LaravelPlugin\Handlers\Eloquent\ModelRelationshipPropertyHandler}'s
 * private `relationExists()`, which is *type-aware* (it must confirm a Relation
 * return type before providing a magic-property type). The two are not the same
 * function and deliberately not merged: that handler is a cache-coupled hot path.
 *
 * @internal
 */
final class RelationResolver
{
    /** @var array<string, bool> Cache for relationMethodExists() keyed by "class::lowername" */
    private static array $methodExistsCache = [];

    /** @var array<string, ?string> Cache for relatedModel() keyed by "class::lowername" */
    private static array $relatedModelCache = [];

    /** @var array<string, bool> Cache for isRelationMethod() keyed by "class::lowername" */
    private static array $isRelationCache = [];

    /**
     * Closures registered with `Model::resolveRelationUsing()`: relation name (exact case) => lowercase registering
     * class => [registering class, closure]. Read lazily: Psalm runs the config's `autoloader` file after plugin init,
     * and that file can register resolvers too.
     *
     * @var ?array<string, array<lowercase-string, array{class-string, \Closure}>>
     */
    private static ?array $resolvers = null;

    /** @var array<string, ?array{0: array{relationClass: class-string<Relation>, relatedModel: ?string, intermediateModel: ?string, pivotModel: ?string, accessor: ?string, pivotColumns: list<string>, pivotTable: string|false|null, pivotVisible: bool, nullable: bool}, 1: ?Union}> keyed by "model::name" */
    private static array $resolverRelationCache = [];

    /** @var array<lowercase-string, list<ClassLikeStorage>> analysed proper descendants, keyed by lowercase model */
    private static array $descendantsCache = [];

    /** Methods a model must keep from Laravel's `Model` for `__call()` to reach a resolver. */
    private const INSTANCE_DISPATCH = ['__call', 'relationresolver'];

    /** What `__callStatic()` consults before it builds the instance: a `#[Scope]` method goes to the builder. */
    private const STATIC_DISPATCH = ['__callstatic', 'isscopemethodwithattribute'];

    public static function reset(): void
    {
        self::$resolvers = null;
        self::$resolverRelationCache = [];
        self::$descendantsCache = [];
        self::$methodExistsCache = [];
        self::$relatedModelCache = [];
        self::$isRelationCache = [];
    }

    /**
     * The relation Laravel builds for `$name` on an instance of `$modelFqcn` through a `resolveRelationUsing()`
     * closure: no real or `@method` method of that name (PHP and `isRelation()` dispatch those first), the model
     * shares Model's registry and keeps Laravel's `__call()` / `relationResolver()`, the closure registered on the
     * model or its nearest ancestor (`relationResolver()` walks `get_parent_class()`, exact-case key) provably builds
     * one relation ({@see RelationMethodParser::parseResolver()}), and no subclass a non-final receiver may be
     * registers the name again. Null when any of that is not proven. A registration on a subclass only never types
     * a parent receiver.
     *
     * @return ?array{relationClass: class-string<Relation>, relatedModel: ?string, intermediateModel: ?string, pivotModel: ?string, accessor: ?string, pivotColumns: list<string>, pivotTable: string|false|null, pivotVisible: bool, nullable: bool}
     */
    public static function resolverRelation(Codebase $codebase, string $modelFqcn, string $name): ?array
    {
        return self::resolverEntry($codebase, $modelFqcn, $name)[0] ?? null;
    }

    /**
     * The return the closure behind {@see resolverRelation()} declares, when the relation rests on that declaration
     * alone (the body proves nothing): the call returns it as declared, its declaring model included.
     */
    public static function resolverDeclaredReturn(Codebase $codebase, string $modelFqcn, string $name): ?Union
    {
        return self::resolverEntry($codebase, $modelFqcn, $name)[1] ?? null;
    }

    /** Whether anything is registered with `resolveRelationUsing()` at all: callers skip name derivation when not. */
    public static function hasResolvers(): bool
    {
        self::$resolvers ??= self::readResolvers();

        return self::$resolvers !== [];
    }

    /**
     * Whether a static call on the model reaches `__call()` the way Laravel's `__callStatic()` does: neither it nor
     * the `#[Scope]` predicate it asks first is overridden.
     *
     * @psalm-capabilities read-props
     */
    public static function forwardsStaticCalls(Codebase $codebase, string $modelFqcn): bool
    {
        $model = ClassLineage::storage($codebase, $modelFqcn);

        return $model instanceof ClassLikeStorage && self::keepsModelMethods($codebase, $model, self::STATIC_DISPATCH);
    }

    /**
     * @return ?array{0: array{relationClass: class-string<Relation>, relatedModel: ?string, intermediateModel: ?string, pivotModel: ?string, accessor: ?string, pivotColumns: list<string>, pivotTable: string|false|null, pivotVisible: bool, nullable: bool}, 1: ?Union}
     */
    private static function resolverEntry(Codebase $codebase, string $modelFqcn, string $name): ?array
    {
        self::$resolvers ??= self::readResolvers();
        // The common case, a name no closure is registered under, costs one isset.
        $registrations = self::$resolvers[$name] ?? null;
        if ($registrations === null) {
            return null;
        }

        // The language server reloads a model's storage without resetting the plugin.
        $key = $modelFqcn . '::' . $name;
        if (!$codebase->server_mode && \array_key_exists($key, self::$resolverRelationCache)) {
            return self::$resolverRelationCache[$key];
        }

        try {
            $entry = self::findResolverRelation($codebase, $modelFqcn, $name, $registrations);
        } catch (\Throwable $throwable) {
            // Property, method, factory and walk providers all land here, and Psalm invokes them without a safety net.
            $codebase->progress->debug("Laravel plugin: resolver relation {$key} failed: {$throwable->getMessage()}\n");

            return null;
        }

        if (!$codebase->server_mode) {
            self::$resolverRelationCache[$key] = $entry;
        }

        return $entry;
    }

    /**
     * @param array<lowercase-string, array{class-string, \Closure}> $registrations
     * @return ?array{0: array{relationClass: class-string<Relation>, relatedModel: ?string, intermediateModel: ?string, pivotModel: ?string, accessor: ?string, pivotColumns: list<string>, pivotTable: string|false|null, pivotVisible: bool, nullable: bool}, 1: ?Union}
     */
    private static function findResolverRelation(Codebase $codebase, string $modelFqcn, string $name, array $registrations): ?array
    {
        $model = ClassLineage::storage($codebase, $modelFqcn);
        $lcName = \strtolower($name);
        if (
            !$model instanceof ClassLikeStorage
            || self::declaresMethod($codebase, $model, $lcName)
            || !self::sharesModelRegistry($codebase, $model, typing: true)
            || !self::keepsModelMethods($codebase, $model, self::INSTANCE_DISPATCH)
        ) {
            return null;
        }

        $resolver = null;
        for ($class = $model; $class instanceof ClassLikeStorage; $class = $class->parent_class === null ? null : ClassLineage::storage($codebase, $class->parent_class)) {
            $resolver = $registrations[\strtolower($class->name)][1] ?? null;
            if ($resolver !== null) {
                break;
            }
        }

        if ($resolver === null) {
            return null;
        }

        // A non-final receiver may be any analysed subclass at runtime: one that registers the name again, declares
        // a method of the name, or dispatches differently would not run this closure.
        if (!$model->final) {
            foreach (self::descendants($codebase, $model) as $descendant) {
                if (
                    isset($registrations[\strtolower($descendant->name)])
                    || self::declaresMethod($codebase, $descendant, $lcName)
                    || !self::sharesModelRegistry($codebase, $descendant, typing: true)
                    || !self::keepsModelMethods($codebase, $descendant, [...self::INSTANCE_DISPATCH, ...self::STATIC_DISPATCH])
                ) {
                    return null;
                }
            }
        }

        return RelationMethodParser::parseResolver($codebase, $resolver, $model->name);
    }

    /**
     * A real method or a `@method` (own, inherited, `static`, or on an implemented interface) of the name: PHP and
     * `isRelation()` dispatch a real one first, and Psalm answers a pseudo one after the providers, so a resolver
     * type would override it.
     *
     * @param lowercase-string $lcName
     * @psalm-mutation-free
     */
    private static function declaresMethod(Codebase $codebase, ClassLikeStorage $storage, string $lcName): bool
    {
        if (
            isset($storage->declaring_method_ids[$lcName])
            || isset($storage->pseudo_methods[$lcName])
            || isset($storage->declaring_pseudo_method_ids[$lcName])
            || isset($storage->pseudo_static_methods[$lcName])
            || isset($storage->declaring_pseudo_static_method_ids[$lcName])
        ) {
            return true;
        }

        foreach ($storage->class_implements as $interface => $_) {
            $interfaceStorage = ClassLineage::storage($codebase, $interface);
            if (isset($interfaceStorage->pseudo_methods[$lcName]) || isset($interfaceStorage->pseudo_static_methods[$lcName])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether each of the model's methods is the one Laravel's `Model` has (or both lack it): an override may
     * dispatch a call differently.
     *
     * @param list<lowercase-string> $lcMethods
     * @psalm-mutation-free
     */
    private static function keepsModelMethods(Codebase $codebase, ClassLikeStorage $model, array $lcMethods): bool
    {
        $base = ClassLineage::storage($codebase, Model::class);
        foreach ($lcMethods as $lcMethod) {
            $own = $model->declaring_method_ids[$lcMethod] ?? null;
            $laravel = $base->declaring_method_ids[$lcMethod] ?? null;
            if (($own === null ? null : (string) $own) !== ($laravel === null ? null : (string) $laravel)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The analysed classes below the model, through each storage's own ancestry. Scanned once per model, and only
     * for a name something is registered under.
     *
     * @return list<ClassLikeStorage>
     */
    private static function descendants(Codebase $codebase, ClassLikeStorage $model): array
    {
        $modelLc = \strtolower($model->name);
        if (!$codebase->server_mode && isset(self::$descendantsCache[$modelLc])) {
            return self::$descendantsCache[$modelLc];
        }

        $descendants = [];
        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            if (isset($storage->parent_classes[$modelLc])) {
                $descendants[] = $storage;
            }
        }

        if (!$codebase->server_mode) {
            self::$descendantsCache[$modelLc] = $descendants;
        }

        return $descendants;
    }

    /**
     * Whether `Model::resolveRelationUsing()` registered this relation for the model, as `relationResolver()` looks
     * it up at runtime: the exact-case name, on the model's own class or an ancestor (`Model` included). With
     * `$orDescendant`, a registration on a subclass counts too, for a receiver that only bounds the runtime class.
     * A model that redeclares `$relationResolvers` has a registry of its own, which the map read here does not describe.
     *
     * @param class-string $modelFqcn
     */
    public static function resolverRegistered(Codebase $codebase, string $modelFqcn, string $relationName, bool $orDescendant): bool
    {
        $model = ClassLineage::storage($codebase, $modelFqcn);
        if (!$model instanceof ClassLikeStorage || !self::sharesModelRegistry($codebase, $model, typing: false)) {
            return false;
        }

        self::$resolvers ??= self::readResolvers();

        foreach (self::$resolvers[$relationName] ?? [] as [$registered]) {
            if (ClassLineage::isA($codebase, $modelFqcn, $registered) || $orDescendant && ClassLineage::isA($codebase, $registered, $modelFqcn)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the model reads the static slot registrations land in: a redeclared property is its own. For typing,
     * a class that uses `HasRelationships` again declines too: its declaring id still names the trait, but the trait's
     * static property may be per using class (it is on PHP 8.5, not on 8.2; the appearing id differs). Existence (#2496)
     * keeps the declaring id only, so a registration in that slot is not reported.
     *
     * @psalm-mutation-free
     */
    private static function sharesModelRegistry(Codebase $codebase, ClassLikeStorage $model, bool $typing): bool
    {
        $base = ClassLineage::storage($codebase, Model::class);
        $declaring = $model->declaring_property_ids['relationResolvers'] ?? null;

        return $declaring !== null
            && $declaring === ($base->declaring_property_ids['relationResolvers'] ?? null)
            && (!$typing || ($model->appearing_property_ids['relationResolvers'] ?? null) === ($base->appearing_property_ids['relationResolvers'] ?? null));
    }

    /** @return array<string, array<lowercase-string, array{class-string, \Closure}>> */
    private static function readResolvers(): array
    {
        // `resolveRelationUsing()` takes a native `Closure`, and `array_replace_recursive()` never descends into one.
        /** @var array<class-string, array<array-key, \Closure>> $registry */
        $registry = (new \ReflectionProperty(Model::class, 'relationResolvers'))->getValue();
        $byName = [];

        foreach ($registry as $class => $resolvers) {
            foreach ($resolvers as $name => $resolver) {
                $byName[(string) $name][\strtolower($class)] = [$class, $resolver];
            }
        }

        return $byName;
    }

    /**
     * Whether the model's method is a relation, as `Factory::__call()` needs it (`$model->{$name}()->getRelated()`):
     * it exists, is not one of `Model`'s own relation builders (`hasMany()`, ...), and either declares a return type
     * naming a `Relation` subclass or declares none and builds one in its body (`RelationMethodParser`). Anything
     * else is not proven, so the caller keeps today's report.
     */
    public static function isRelationMethod(Codebase $codebase, string $modelFqcn, string $relationName): bool
    {
        $lcName = \strtolower($relationName);

        return self::$isRelationCache[$modelFqcn . '::' . $lcName] ??= self::resolveIsRelationMethod($codebase, $modelFqcn, $lcName);
    }

    private static function resolveIsRelationMethod(Codebase $codebase, string $modelFqcn, string $lcName): bool
    {
        if (!self::relationMethodExists($codebase, $modelFqcn, $lcName)) {
            return false;
        }

        $declaring = ClassLineage::storage($codebase, $modelFqcn)->declaring_method_ids[$lcName] ?? null;
        $base = ClassLineage::storage($codebase, Model::class)->declaring_method_ids[$lcName] ?? null;
        if ($declaring !== null && $base !== null && (string) $declaring === (string) $base) {
            return false;
        }

        $selfClass = $modelFqcn;
        try {
            $returnType = $codebase->getMethodReturnType($modelFqcn . '::' . $lcName, $selfClass);
        } catch (\InvalidArgumentException|\UnexpectedValueException) {
            return false;
        }

        if ($returnType instanceof Union) {
            foreach ($returnType->getAtomicTypes() as $atomic) {
                if ($atomic instanceof TNamedObject && ClassLineage::isA($codebase, $atomic->value, Relation::class)) {
                    return true;
                }
            }

            return false;
        }

        return RelationMethodParser::parse($codebase, $modelFqcn, $lcName) !== null;
    }

    /**
     * Whether a method with this name exists on the model — either a real
     * method (including inherited / trait methods) or a `@method` pseudo-method.
     *
     * The lookup is case-insensitive because PHP method dispatch is: Laravel
     * resolves `with('Posts')` to the `posts()` method at runtime, so a
     * capitalized relation name must not be reported as undefined.
     */
    public static function relationMethodExists(Codebase $codebase, string $modelFqcn, string $relationName): bool
    {
        $methodId = $modelFqcn . '::' . \strtolower($relationName);

        if (\array_key_exists($methodId, self::$methodExistsCache)) {
            return self::$methodExistsCache[$methodId];
        }

        // with_pseudo: true covers both real (declaring_method_ids) and
        // `@method`-declared (declaring_pseudo_method_ids) relation methods, so
        // a single call answers the existence question for both forms.
        // is_used: false keeps this an existence probe — it must not mark the
        // relation method as used and skew unused-code analysis.
        $exists = $codebase->methodExists($methodId, is_used: false, with_pseudo: true);
        self::$methodExistsCache[$methodId] = $exists;

        return $exists;
    }

    /**
     * Whether a class below the model has a method with this name. A base model's static type only bounds the
     * runtime class: `$base->load('ownedBy')` is valid when the instance is a subclass that defines the relation.
     *
     * Subclasses are found through each storage's own ancestry, not Psalm's `dependent_classlikes`: that map also
     * lists `@mixin` hosts, which are not subclasses, and keeps names a `reloadFiles()` has since removed. The scan
     * is uncached for the same reason and runs only for a name the model itself lacks; the alias-aware ancestry
     * check is limited to project classes, since a vendor class cannot extend a project model.
     *
     * @param class-string $modelFqcn
     */
    public static function relationMethodExistsOnDescendant(Codebase $codebase, string $modelFqcn, string $relationName): bool
    {
        $modelLc = \strtolower(ClassLineage::canonicalName($codebase, $modelFqcn));

        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            if (
                (isset($storage->parent_classes[$modelLc]) || $storage->user_defined && ClassLineage::isA($codebase, $storage->name, $modelFqcn))
                && self::relationMethodExists($codebase, $storage->name, $relationName)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the related model FQCN of a relation, for walking dot-notation
     * chains. Returns null when the target cannot be statically determined
     * (polymorphic `morphTo`, dynamic class-string argument, or a relation with
     * no parseable body and no generic return type).
     *
     * @return ?string FQCN of the related model
     */
    public static function relatedModel(Codebase $codebase, string $modelFqcn, string $relationName): ?string
    {
        $methodId = $modelFqcn . '::' . \strtolower($relationName);

        if (\array_key_exists($methodId, self::$relatedModelCache)) {
            return self::$relatedModelCache[$methodId];
        }

        $related = self::resolveRelatedModel($codebase, $modelFqcn, $relationName);
        self::$relatedModelCache[$methodId] = $related;

        return $related;
    }

    private static function resolveRelatedModel(Codebase $codebase, string $modelFqcn, string $relationName): ?string
    {
        // Tier 1: parse the relationship method body for the related class-string
        // argument (e.g. $this->hasMany(Comment::class)). Covers user models with
        // or without a declared return type.
        $parsed = RelationMethodParser::parse($codebase, $modelFqcn, $relationName);
        if ($parsed !== null && $parsed['relatedModel'] !== null) {
            return $parsed['relatedModel'];
        }

        // Tier 2: read the first generic parameter of the declared return type
        // (e.g. @return HasMany<Comment, Post>). Covers stubbed relations and
        // relations annotated with generics but no parseable factory call.
        $selfClass = $modelFqcn;
        try {
            $returnType = $codebase->getMethodReturnType($modelFqcn . '::' . \strtolower($relationName), $selfClass);
        } catch (\InvalidArgumentException|\UnexpectedValueException $e) {
            // getMethodReturnType() reaches Methods::getStorage(), which throws
            // UnexpectedValueException on a storage inconsistency (e.g. missing
            // declaring/appearing storage) in addition to InvalidArgumentException.
            // Catch both so a resolution failure defers instead of aborting the run,
            // matching RelationMethodParser's storage-access catch.
            $codebase->progress->debug(
                "Laravel plugin: could not get return type for {$modelFqcn}::{$relationName}: {$e->getMessage()}\n",
            );
            return null;
        }

        return self::extractRelatedFromReturnType($codebase, $returnType);
    }

    /**
     * Extract the related model FQCN from the first generic parameter of a
     * `Relation<TRelated, ...>` return type.
     *
     * @psalm-mutation-free
     */
    private static function extractRelatedFromReturnType(Codebase $codebase, ?Union $returnType): ?string
    {
        if (!$returnType instanceof Union) {
            return null;
        }

        foreach ($returnType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TGenericObject || !ClassLineage::isA($codebase, $atomic->value, Relation::class)) {
                continue;
            }

            return self::singleModel($codebase, $atomic->type_params[0] ?? null);
        }

        return null;
    }

    /**
     * The model FQCN when the type resolves to exactly one model, else null. A
     * multi-model union is polymorphic (a `morphTo`'s TRelated, e.g.
     * `MorphTo<Vehicle|WorkOrder, $this>`) and cannot be pinned to one target for
     * dot-notation walking, so it defers rather than guessing one arm. The declared
     * generic is read from method storage and keeps this decision independent of
     * call-site receiver expansion.
     *
     * @psalm-mutation-free
     */
    private static function singleModel(Codebase $codebase, ?Union $type): ?string
    {
        if (!$type instanceof Union) {
            return null;
        }

        $model = null;

        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject || !ClassLineage::isA($codebase, $atomic->value, Model::class)) {
                continue;
            }

            if ($model !== null && \strtolower($model) !== \strtolower($atomic->value)) {
                return null;
            }

            $model = $atomic->value;
        }

        return $model;
    }
}
