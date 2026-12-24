<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Psalm\Codebase;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Handlers\Eloquent\RelationMethodParser;
use Psalm\LaravelPlugin\Internal\ClassLineage;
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
     * Relation names registered with `Model::resolveRelationUsing()`, keyed by the registering class. Read lazily:
     * Psalm runs the config's `autoloader` file after plugin init, and that file can register resolvers too.
     * Closures are not kept.
     *
     * @var ?array<class-string, array<string, true>>
     */
    private static ?array $resolverNames = null;

    public static function reset(): void
    {
        self::$resolverNames = null;
        self::$methodExistsCache = [];
        self::$relatedModelCache = [];
        self::$isRelationCache = [];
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
        if (!self::sharesModelRegistry($codebase, $modelFqcn)) {
            return false;
        }

        self::$resolverNames ??= self::readResolverNames();

        foreach (self::$resolverNames as $registered => $names) {
            if (!isset($names[$relationName])) {
                continue;
            }

            if ($orDescendant && ClassLineage::isA($codebase, $registered, $modelFqcn)) {
                return true;
            }

            // A copy: isA() asserts on the variable it is given, which Psalm 6 carries into the next iteration.
            $model = $modelFqcn;
            if (ClassLineage::isA($codebase, $model, $registered)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A model whose storage is unknown is not proven to share Model's registry.
     *
     * @psalm-mutation-free
     */
    private static function sharesModelRegistry(Codebase $codebase, string $modelFqcn): bool
    {
        $declaring = ClassLineage::storage($codebase, $modelFqcn)->declaring_property_ids['relationResolvers'] ?? null;

        return $declaring !== null
            && $declaring === (ClassLineage::storage($codebase, Model::class)->declaring_property_ids['relationResolvers'] ?? null);
    }

    /** @return array<class-string, array<string, true>> */
    private static function readResolverNames(): array
    {
        /** @var array<class-string, array<string, mixed>> $registry */
        $registry = (new \ReflectionProperty(Model::class, 'relationResolvers'))->getValue();
        $names = [];

        foreach ($registry as $class => $resolvers) {
            $names[$class] = \array_fill_keys(\array_keys($resolvers), true);
        }

        return $names;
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

        $declaring = ClassLineage::storage($codebase, $modelFqcn)?->declaring_method_ids[$lcName] ?? null;
        $base = ClassLineage::storage($codebase, Model::class)?->declaring_method_ids[$lcName] ?? null;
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
        // Psalm 6's public Codebase::methodExists() has no with_pseudo param and
        // always calls through with it false, unlike Psalm 7 — bypass to the
        // internal Methods::methodExists() to reach the pseudo-inclusive form.
        $exists = $codebase->methods->methodExists(
            new MethodIdentifier($modelFqcn, \strtolower($relationName)),
            is_used: false,
            with_pseudo: true,
        );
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
