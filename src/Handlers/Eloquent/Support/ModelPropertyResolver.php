<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use PhpParser\Node\Expr\MethodCall;
use Psalm\Codebase;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
// UnionTypeComparator is in Psalm\Internal\* but is the established convention for
// type-containment checks in plugins (Psalm's own bundled providers use it directly,
// and several other handlers in this codebase already depend on Psalm\Internal\*).
// Re-verify when bumping Psalm to a new minor/major version.
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ColumnInfo;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelPropertyHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\ColumnTypeMapper;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\NodeTypeProvider;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TIterable;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Shared utilities for resolving model property types from @property annotations.
 *
 * Used by BuilderPluckHandler and CollectionPluckHandler to avoid duplicating the
 * property lookup and argument extraction logic.
 *
 * @internal
 */
final class ModelPropertyResolver
{
    /**
     * Extract a Model class-string from a Union type, if it contains one.
     *
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    public static function extractModelFromUnion(?Union $type, Codebase $codebase): ?string
    {
        if (!$type instanceof \Psalm\Type\Union) {
            return null;
        }

        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNamedObject && ClassLineage::isA($codebase, $atomic->value, Model::class)) {
                return $atomic->value;
            }
        }

        return null;
    }

    /**
     * @param non-empty-list<Union>|null $templateParams
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    public static function resolveExactlyOneModelClass(
        ?array $templateParams,
        int $modelTemplateIndex,
        ?Union $lhsType,
        Codebase $codebase,
    ): ?string {
        $template = $templateParams[$modelTemplateIndex] ?? null;
        $modelClass = self::extractExactlyOneModelFromUnion($template, $codebase);
        if ($modelClass !== null || !$lhsType instanceof Union
            || $template !== null && self::extractModelFromUnion($template, $codebase) !== null) {
            return $modelClass;
        }

        foreach ($lhsType->getAtomicTypes() as $atomic) {
            $atomicType = new Union([$atomic]);
            $resolved = self::extractModelFromLhsType($atomicType, $modelTemplateIndex, $codebase)
                ?? self::extractModelFromLhsBuilderExtends($atomicType, $codebase)
                ?? self::extractModelFromLhsCollectionExtends($atomicType, $codebase);

            if ($resolved === null || ($modelClass !== null && $modelClass !== $resolved)) {
                return null;
            }

            $modelClass = $resolved;
        }

        return $modelClass;
    }

    /**
     * The one model an Eloquent Builder call queries. The event carries the called class with the receiver's own type
     * params, so the model is read from the template that class binds to `Builder`'s `TModel`, not from the first one.
     *
     * @return class-string<Model>|null
     */
    public static function resolveQueriedModel(MethodReturnTypeProviderEvent $event): ?string
    {
        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $typeParams = $event->getTemplateTypeParameters();
        $receiver = $typeParams === null ? new TNamedObject($class) : new TGenericObject($class, $typeParams);
        $codebase = $event->getSource()->getCodebase();
        $model = ClassLineage::projectedTemplate($codebase, $receiver, Builder::class, 'TModel');

        // Psalm 6 does not bind the mixin's type params: for `$user->posts()->value()` TModel arrives as the relation's
        // own `TRelatedModel`, so its value is read from the type of the relation.
        $forwarded = $model instanceof Union && $model->isSingle() ? $model->getSingleAtomic() : null;
        $stmt = $event->getStmt();
        if ($forwarded instanceof TTemplateParam && $stmt instanceof MethodCall) {
            $relation = $event->getSource()->getNodeTypeProvider()->getType($stmt->var);
            $relation = $relation instanceof Union && $relation->isSingle() ? $relation->getSingleAtomic() : null;
            /** @var class-string $definingClass */
            $definingClass = $forwarded->defining_class;
            $model = $relation instanceof TNamedObject
                ? ClassLineage::projectedTemplate($codebase, $relation, $definingClass, $forwarded->param_name)
                : null;
        }

        return self::extractExactlyOneModelFromUnion($model, $codebase);
    }

    /**
     * Public: also shared with {@see \Psalm\LaravelPlugin\Handlers\Support\ArrPluckHandler}
     * via {@see self::extractModelFromIterableValueType()}.
     *
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    public static function extractExactlyOneModelFromUnion(?Union $type, Codebase $codebase): ?string
    {
        $modelClass = null;
        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            if (!$atomic instanceof TNamedObject || !ClassLineage::isA($codebase, $atomic->value, Model::class)
                || ($modelClass !== null && $modelClass !== $atomic->value)) {
                return null;
            }

            $modelClass = $atomic->value;
        }

        return $modelClass;
    }

    /**
     * Extract a single Model class-string from the element type of an iterable-shaped
     * argument (Collection<TKey, Model>, array<TKey, Model>, array{0: Model, ...},
     * iterable<TKey, Model>). Used by `Arr::pluck()`, which has no generic receiver to
     * read a template parameter off, unlike Builder/Collection::pluck() above.
     *
     * Declines (null) on a multi-atomic union, `mixed`, a bare `array`/`iterable` with
     * no value type param, and any non-`Enumerable` object.
     *
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    public static function extractModelFromIterableValueType(?Union $argType, Codebase $codebase): ?string
    {
        if (!$argType instanceof Union || !$argType->isSingle()) {
            return null;
        }

        $atomic = $argType->getSingleAtomic();

        if ($atomic instanceof TKeyedArray) {
            return self::extractExactlyOneModelFromUnion($atomic->getGenericValueType(), $codebase);
        }

        if ($atomic instanceof TArray || $atomic instanceof TIterable) {
            return self::extractExactlyOneModelFromUnion($atomic->type_params[1], $codebase);
        }

        if ($atomic instanceof TGenericObject && \count($atomic->type_params) >= 2
            && ClassLineage::isA($codebase, $atomic->value, Enumerable::class)) {
            return self::extractExactlyOneModelFromUnion($atomic->type_params[1], $codebase);
        }

        return null;
    }

    /**
     * Build a typed Collection return type for pluck().
     *
     * Resolves the model property type from @property annotations and determines
     * the key type. Returns null if any step fails, causing the handler to fall
     * back to Psalm's default type inference.
     *
     * @param list<\PhpParser\Node\Arg> $args             Call arguments
     * @param non-empty-list<Union>|null $templateParams   Template type parameters from the event
     * @param int $modelTemplateIndex                      Which template parameter holds the Model type
     *                                                     (0 for Builder<TModel>, 1 for Collection<TKey, TModel>)
     * @param \PhpParser\Node\Expr|null $lhsExpr           The method call's left-hand-side expression
     *                                                     (e.g. `$customer->vehicles()` for `$customer->vehicles()->pluck()`).
     *                                                     Used as a fallback when the event's template parameters are
     *                                                     unsubstituted templates (Psalm's @mixin chain limitation).
     * @param bool $queryPath                              True for a pluck() that runs a query (Eloquent Builder or a
     *                                                     relation forwarding to it): see {@see self::resolvePluckColumnTypes()}.
     */
    public static function resolvePluckReturnType(
        array $args,
        ?array $templateParams,
        int $modelTemplateIndex,
        NodeTypeProvider $nodeTypeProvider,
        Codebase $codebase,
        ?\PhpParser\Node\Expr $lhsExpr = null,
        bool $queryPath = false,
    ): ?Union {
        if ($args === []) {
            return null;
        }

        $modelClass = self::extractModelFromUnion($templateParams[$modelTemplateIndex] ?? null, $codebase);

        // When the call is reached via Psalm's @mixin chain (e.g. $relation->pluck()
        // forwards to Builder<TRelatedModel>), the event's template parameters can
        // still contain the *unsubstituted* template (TTemplateParam) instead of the
        // concrete model. Fall back to inspecting the call's LHS expression, whose
        // type carries the concrete generic arguments.
        if ($modelClass === null && $lhsExpr instanceof \PhpParser\Node\Expr) {
            $lhsType = $nodeTypeProvider->getType($lhsExpr);
            $modelClass = self::extractModelFromLhsType($lhsType, $modelTemplateIndex, $codebase);

            // A non-generic custom Collection subclass (`final class TaskCollection extends
            // Collection<int, Task> {}`, no own @template) is neither generic itself nor a
            // TGenericObject LHS: read the model from its `@extends` binding (issue #1295).
            if ($modelClass === null) {
                $modelClass = self::extractModelFromLhsCollectionExtends($lhsType, $codebase);
            }
        }

        if ($modelClass === null) {
            return null;
        }

        // Builder::pluck($column, $key) vs Collection::pluck($value, $key): a named call can reorder them.
        $valueArg = ArgUtil::byNameOrPosition($args, 0, $queryPath ? 'column' : 'value');

        // A spread may supply `$key`, whose absence selects the sequential-key shape.
        if (!$valueArg instanceof \PhpParser\Node\Arg || ArgUtil::hasUnpack($args)) {
            return null;
        }

        $resolved = self::resolvePluckColumnTypes(
            valueArg: $valueArg,
            keyArg: ArgUtil::byNameOrPosition($args, 1, 'key'),
            modelClass: $modelClass,
            nodeTypeProvider: $nodeTypeProvider,
            codebase: $codebase,
            queryPath: $queryPath,
        );
        if ($resolved === null) {
            return null;
        }

        [$keyType, $propertyType] = $resolved;

        return new Union([
            new TGenericObject(Collection::class, [$keyType, $propertyType]),
        ]);
    }

    /**
     * Resolve the [TKey, TValue] pair for a pluck($value, $key)-shaped call against a
     * known model. Shared core behind {@see self::resolvePluckReturnType()} and
     * {@see \Psalm\LaravelPlugin\Handlers\Support\ArrPluckHandler}, which differ only in
     * how $modelClass is resolved (template parameter vs. argument element type).
     *
     * $valueArg/$keyArg are the arguments the caller already bound to the value and key parameters
     * ({@see self::resolvePluckReturnType()} and ArrPluckHandler do so, honouring named arguments).
     *
     * $queryPath: Eloquent `Builder::pluck()` runs the query and hydrates ONLY the value column through the
     * model, so its key column is the raw driver value: a date key (the implicit date cast of a `getDates()`
     * column included) then takes the schema type, not Carbon. The in-memory paths keep the cast-aware type.
     *
     * @param class-string<Model> $modelClass
     * @return array{Union, Union}|null [keyType, valueType]; null when the column isn't a
     *         string literal, or neither axis narrowed past mixed/array-key.
     */
    public static function resolvePluckColumnTypes(
        \PhpParser\Node\Arg $valueArg,
        ?\PhpParser\Node\Arg $keyArg,
        string $modelClass,
        NodeTypeProvider $nodeTypeProvider,
        Codebase $codebase,
        bool $queryPath = false,
    ): ?array {
        $argType = $nodeTypeProvider->getType($valueArg->value);
        if (!$argType instanceof Union || !$argType->isSingleStringLiteral()) {
            return null;
        }

        $columnName = $argType->getSingleStringLiteral()->value;

        // The value column is often not a @property: raw select aliases and computed
        // columns (`selectRaw('COUNT(*) AS cnt')`) have no model annotation to resolve.
        // Don't bail on that alone — fall back to mixed for the value and still attempt
        // to narrow the key below, since the two axes are independent.
        //
        // resolveColumnType() so a column with no @property still narrows from
        // migration schema / casts, mirroring ordinary `$model->column` reads and
        // BuilderAggregateHandler's column resolution.
        $resolvedPropertyType = ModelPropertyHandler::resolveColumnType($codebase, $modelClass, $columnName);
        $valueResolved = $resolvedPropertyType instanceof Union;
        $propertyType = $resolvedPropertyType ?? Type::getMixed();

        // Determine key type:
        //   - no $key argument        → int, always (Laravel's positional pluck() yields
        //                                sequential int keys regardless of the value column)
        //   - $key arg with @property → @property type if subset of array-key, else array-key
        //   - $key arg without @property → array-key
        //
        // We only adopt the @property type when it is a subset of int|string, because
        // Collection<TKey, TValue> requires TKey to be array-key. A property declared as
        // CarbonInterface|null (cast type) would produce an invalid TKey, so we fall back.
        $keyResolved = !$keyArg instanceof \PhpParser\Node\Arg;
        $keyType = Type::getInt();
        if ($keyArg instanceof \PhpParser\Node\Arg) {
            $resolvedKeyType = self::resolveKeyType(
                keyArg: $keyArg,
                modelClass: $modelClass,
                nodeTypeProvider: $nodeTypeProvider,
                codebase: $codebase,
                queryPath: $queryPath,
            );
            $keyResolved = $resolvedKeyType instanceof Union;
            $keyType = $resolvedKeyType ?? Type::getArrayKey();
        }

        // Neither axis narrowed past the stub's default `array-key, mixed` — defer to
        // the caller's own default instead of constructing an identical type here.
        if (!$valueResolved && !$keyResolved) {
            return null;
        }

        return [$keyType, $propertyType];
    }

    /**
     * Extract a Model class-string from the call's LHS type at the given template index.
     *
     * The LHS type (e.g. HasMany<Vehicle, Customer>) carries concrete generic arguments
     * even when the event's template parameters do not, because @mixin forwarding can
     * leave the template unsubstituted by the time the return-type provider runs.
     * Inner model unions must agree; outer LHS atomics retain first-match behavior.
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    private static function extractModelFromLhsType(?Union $lhsType, int $modelTemplateIndex, Codebase $codebase): ?string
    {
        if (!$lhsType instanceof Union) {
            return null;
        }

        foreach ($lhsType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TGenericObject) {
                continue;
            }

            $modelType = $atomic->type_params[$modelTemplateIndex] ?? null;
            $modelClass = self::extractExactlyOneModelFromUnion($modelType, $codebase);
            if ($modelClass !== null) {
                return $modelClass;
            }
        }

        return null;
    }

    /**
     * Resolve TModel for a custom, non-generic Builder subclass from its classlike
     * storage's `@extends Builder<TModel>` binding.
     *
     * `ClassLikeStorageProvider::get()` lowercases internally, so the FQCN is passed
     * through untouched. `template_extended_params` is keyed on the canonical class
     * name (`$parent_storage->name`), which matches `Builder::class` for any
     * vendor-stable Laravel install, and flattens through intermediate,
     * non-generic ancestors (e.g. `TaskBuilder extends BaseTaskBuilder extends
     * Builder`), so deeper inheritance chains resolve the same way.
     *
     * A generic custom builder (`@template T of Model` / `@extends Builder<T>`),
     * used as `TaskBuilder<Task>`, is a TGenericObject and already handled by
     * {@see self::extractModelFromLhsType()}; when reached from here instead, its
     * own TModel binding resolves to the unsubstituted template `T`, which
     * {@see self::extractExactlyOneModelFromUnion()} does not recognize as a Model, so this
     * method correctly yields null for that case rather than a wrong binding.
     *
     * Public: shared with {@see \Psalm\LaravelPlugin\Handlers\Eloquent\BuilderAggregateHandler},
     * which has the identical non-generic-custom-builder gap for sum()/avg()/min()/max()
     * (issue #1294).
     * Outer LHS atomics retain the same first-match limitation.
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    public static function extractModelFromLhsBuilderExtends(?Union $lhsType, Codebase $codebase): ?string
    {
        if (!$lhsType instanceof Union) {
            return null;
        }

        foreach ($lhsType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject) {
                continue;
            }

            try {
                $classStorage = $codebase->classlike_storage_provider->get($atomic->value);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $modelClass = self::extractExactlyOneModelFromUnion(
                $classStorage->template_extended_params[Builder::class]['TModel'] ?? null,
                $codebase,
            );
            if ($modelClass !== null) {
                return $modelClass;
            }
        }

        return null;
    }

    /**
     * Resolve TModel for a custom, non-generic Collection subclass from its classlike
     * storage's `@extends Collection<TKey, TModel>` binding — the Collection-side
     * analogue of {@see self::extractModelFromLhsBuilderExtends()} (issue #1295).
     *
     * Checks two ancestor keys, in order, because Psalm's Populator flattens the
     * *entire* generic ancestry into `template_extended_params`, not just the direct
     * parent, and a custom collection can be declared against either level:
     *
     * 1. `Illuminate\Database\Eloquent\Collection::class`, template `TModel` — matches
     *    how users actually write `@extends Collection<int, Task>` in the standard
     *    pattern (`Collection` there resolves to the Eloquent subclass), verified
     *    empirically against a fixture shaped exactly like that (`InvoiceCollection`):
     *    `template_extended_params['Illuminate\Database\Eloquent\Collection'] =
     *    ['TKey' => int, 'TModel' => Invoice]`.
     * 2. `Illuminate\Support\Collection::class`, template `TValue` — covers a custom
     *    collection extending the base Support collection directly, without going
     *    through the Eloquent subclass. The same fixture also carries this entry
     *    (`Eloquent\Collection<TKey, TModel> extends Support\Collection<TKey,
     *    TModel>`, so it flattens through): `template_extended_params
     *    ['Illuminate\Support\Collection'] = ['TKey' => int, 'TValue' => Invoice]`.
     * Outer LHS atomics retain the same first-match limitation.
     * @return class-string<Model>|null
     * @psalm-mutation-free
     */
    private static function extractModelFromLhsCollectionExtends(?Union $lhsType, Codebase $codebase): ?string
    {
        if (!$lhsType instanceof Union) {
            return null;
        }

        foreach ($lhsType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject) {
                continue;
            }

            try {
                $classStorage = $codebase->classlike_storage_provider->get($atomic->value);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $modelClass = self::extractExactlyOneModelFromUnion(
                $classStorage->template_extended_params[EloquentCollection::class]['TModel'] ?? null,
                $codebase,
            ) ?? self::extractExactlyOneModelFromUnion(
                $classStorage->template_extended_params[Collection::class]['TValue'] ?? null,
                $codebase,
            );
            if ($modelClass !== null) {
                return $modelClass;
            }
        }

        return null;
    }

    /**
     * Resolve the TKey type for pluck($value, $key) when a key argument is provided.
     *
     * Returns the @property type of the key column when it is a subset of array-key
     * (int|string); otherwise returns null — the caller falls back to array-key, but
     * needs to know whether narrowing actually happened (a raw-alias value column
     * combined with an equally-unresolved key column means neither axis narrowed, so
     * the caller defers to the stub entirely instead of restating its default).
     *
     * On the query path ({@see self::resolvePluckColumnTypes()}) a DATE key takes the column's raw schema type.
     * Every other key keeps the cast-aware type; an in-memory date key is no array-key (Arr::pluck() stringifies
     * it through the configured `toStringFormat`, which can be numeric), so it falls back like any object.
     *
     * @param class-string<Model> $modelClass
     */
    private static function resolveKeyType(
        \PhpParser\Node\Arg $keyArg,
        string $modelClass,
        NodeTypeProvider $nodeTypeProvider,
        Codebase $codebase,
        bool $queryPath = false,
    ): ?Union {
        // Cheap AST pre-check: avoid a NodeTypeProvider lookup for non-literal key columns,
        // which is the common case (variables, expressions).
        if (!$keyArg->value instanceof \PhpParser\Node\Scalar\String_) {
            $keyArgType = $nodeTypeProvider->getType($keyArg->value);
            if (!$keyArgType instanceof Union || !$keyArgType->isSingleStringLiteral()) {
                return null;
            }

            $keyColumn = $keyArgType->getSingleStringLiteral()->value;
        } else {
            $keyColumn = $keyArg->value->value;
        }

        // Registry-aware resolution (see resolvePluckReturnType() above): a key column
        // with no @property still narrows from migration schema / casts.
        $keyPropertyType = ModelPropertyHandler::resolveColumnType($codebase, $modelClass, $keyColumn);
        if (!$keyPropertyType instanceof Union) {
            return null;
        }

        // Only a date key changes: Builder::pluck() leaves the key raw, and a date's raw string ('Y-m-d H:i:s')
        // is never integer-form. Every other cast keeps the cast-aware type: a raw schema type can disagree with
        // the PHP key (a `bool` column cast to `int`, an enum over '1'|'2').
        $isDate = false;
        foreach ($keyPropertyType->getAtomicTypes() as $atomic) {
            $isDate = $isDate || self::isDateObject($codebase, $atomic);
        }

        if ($isDate && $queryPath) {
            $keyPropertyType = self::resolveRawKeyType($modelClass, $keyColumn) ?? $keyPropertyType;
        }

        if (!UnionTypeComparator::isContainedBy($codebase, $keyPropertyType, Type::getArrayKey())) {
            return null;
        }

        return $keyPropertyType;
    }

    /**
     * Raw driver type of a schema column, nullability included (a NULL key is no array-key, as for a nullable
     * property); null when the model or the column is unknown.
     *
     * @param class-string<Model> $modelClass
     */
    private static function resolveRawKeyType(string $modelClass, string $keyColumn): ?Union
    {
        $column = ModelMetadataRegistry::for($modelClass)?->schema()->column($keyColumn);
        if (!$column instanceof ColumnInfo) {
            return null;
        }

        $raw = ColumnTypeMapper::mapBaseType($column);

        return $column->nullable ? Type::combineUnionTypes($raw, Type::getNull()) : $raw;
    }

    /**
     * Whether the atomic is an object of the `DateTimeInterface` lineage (Carbon and friends), by Psalm storage.
     *
     * @psalm-mutation-free
     */
    private static function isDateObject(Codebase $codebase, Atomic $atomic): bool
    {
        return $atomic instanceof TNamedObject && ClassLineage::isA($codebase, $atomic->value, \DateTimeInterface::class);
    }
}
