<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Types `Builder::value()`, `valueOrFail()` and `soleValue()` as the model attribute Laravel reads from the
 * first/sole result (`$result->{Str::afterLast($column, '.')}`): `T|null` for `value()`, `T` for the others.
 *
 * `T` is the type of `$model->column` ({@see ModelPropertyHandler::resolveAttributeReadType()}), so accessors
 * and casts apply, unlike {@see BuilderPluckHandler}, which reads the raw column. Anything not proven declines
 * to the stub's `mixed`.
 *
 * @internal
 */
final class BuilderValueHandler implements MethodReturnTypeProviderInterface
{
    /**
     * Each method with the builder methods whose override changes the model it hydrates; the deeper delegates
     * (`get()`, `newFromBuilder()`) are an accepted gap.
     */
    private const DELEGATES = [
        'value' => ['value', 'first'],
        'valueorfail' => ['valueorfail', 'firstorfail', 'first'],
        'solevalue' => ['solevalue', 'sole'],
    ];
    /**
     * The classes Laravel declares the six methods on: `Builder` itself, and `BuildsQueries` for `first()` on a subclass.
     *
     * @var list<lowercase-string>
     */
    private const STOCK_DECLARING_CLASSES = ['illuminate\\database\\eloquent\\builder', 'illuminate\\database\\concerns\\buildsqueries'];

    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Builder::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        if (!in_array($method, ['value', 'valueorfail', 'solevalue'], true)) {
            return null;
        }

        $columnArg = ArgUtil::byNameOrPosition($event->getCallArgs(), 0, 'column');
        if (!$columnArg instanceof \PhpParser\Node\Arg) {
            return null;
        }

        $source = $event->getSource();
        $columnType = $source->getNodeTypeProvider()->getType($columnArg->value);
        if (!$columnType instanceof Union || !$columnType->isSingleStringLiteral()) {
            return null;
        }

        $codebase = $source->getCodebase();
        $models = self::receiverModels($event, $codebase);
        if ($models === null) {
            return null;
        }

        // The receiver's own builder, which need not be the model's registered one (`SeparateBuilder extends Builder<M>`).
        $called = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        if (\strtolower($called) !== \strtolower(Builder::class) && ClassLineage::isA($codebase, $called, Builder::class)
            && self::builderOverrides($codebase, $called, self::DELEGATES[$method])
        ) {
            return null;
        }

        $type = self::resolveReadType($codebase, $models, $method, $columnType->getSingleStringLiteral()->value);

        return $type instanceof Union && $method === 'value' ? Type::combineUnionTypes($type, Type::getNull()) : $type;
    }

    /**
     * The attribute type across every model the builder may query; null when any of them is not proven.
     *
     * A column with a `.` is read after its last dot, so the prefix must be the model's own table: any other
     * prefix selects a column the model's attribute of that name may not describe.
     *
     * @param non-empty-list<class-string<Model>> $models
     * @param lowercase-string $method
     * @internal public for unit tests
     */
    public static function resolveReadType(Codebase $codebase, array $models, string $method, string $column): ?Union
    {
        // `table as t.col`, `col as alias` and a JSON selector (`col->key`, a json_extract) select another key than
        // the one Laravel reads. Plain spaces are a name.
        if (\preg_match('/\sas\s/i', $column) === 1 || \str_contains($column, '->')) {
            return null;
        }

        $result = null;

        foreach ($models as $model) {
            if (self::modelBuilderOverrides($codebase, $model, $method)) {
                return null;
            }

            $metadata = ModelMetadataRegistry::for($model);

            $attribute = $column;
            $dot = \strrpos($column, '.');
            if ($dot !== false) {
                if ($metadata?->table !== \substr($column, 0, $dot)) {
                    return null;
                }

                $attribute = \substr($column, $dot + 1);
            }

            if (self::isPublicNativeProperty($codebase, $model, $attribute)) {
                return null;
            }

            $type = ModelPropertyHandler::resolveAttributeReadType($codebase, $model, $attribute);
            if (!$type instanceof Union) {
                return null;
            }

            $result = $result instanceof Union ? Type::combineUnionTypes($result, $type) : $type;
        }

        return $result;
    }

    /**
     * `$result->{$column}` of a public property the model class declares (`exists`, `timestamps`, a user's own)
     * is that property, not the attribute.
     *
     * @psalm-mutation-free
     */
    private static function isPublicNativeProperty(Codebase $codebase, string $model, string $attribute): bool
    {
        try {
            $declaring = $codebase->classlike_storage_provider->get($model)->declaring_property_ids[$attribute] ?? null;
            if ($declaring === null) {
                return false;
            }

            $property = $codebase->classlike_storage_provider->get($declaring)->properties[$attribute] ?? null;
        } catch (\InvalidArgumentException) {
            return true;
        }

        return $property === null || $property->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC;
    }

    /**
     * Psalm hands the provider the called class's OWN type arguments, so a builder's model is found structurally:
     * a subclass of `Builder` binds `TModel` through its storage (`@extends Builder<...>`), which names either a
     * concrete model or one of its own templates (read at that template's index). Only `Builder` itself, and
     * relations forwarding to it, carry the model in the first argument.
     *
     * @return non-empty-list<class-string<Model>>|null
     * @psalm-mutation-free
     */
    private static function receiverModels(MethodReturnTypeProviderEvent $event, Codebase $codebase): ?array
    {
        $templateParams = $event->getTemplateTypeParameters();
        $called = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $modelType = $templateParams[0] ?? null;

        if (\strtolower($called) !== \strtolower(Builder::class) && ClassLineage::isA($codebase, $called, Builder::class)) {
            try {
                $storage = $codebase->classlike_storage_provider->get($called);
            } catch (\InvalidArgumentException) {
                return null;
            }

            $modelType = $storage->template_extended_params[Builder::class]['TModel'] ?? null;
            $own = $modelType?->isSingleAtomic() === true ? $modelType->getSingleAtomic() : null;

            // An intermediate generic ancestor keeps its own template here (`@extends VehicleBuilder<T>`): follow
            // the called class's binding of it until a template of the called class, or a concrete type, remains.
            for ($hops = 0; $own instanceof TTemplateParam && \strtolower($own->defining_class) !== \strtolower($storage->name); ++$hops) {
                $bound = $hops < 8 ? $storage->template_extended_params[$own->defining_class][$own->param_name] ?? null : null;
                $own = $bound?->isSingleAtomic() === true ? $bound->getSingleAtomic() : null;
                $modelType = $bound;
            }

            if ($own instanceof TTemplateParam) {
                $index = \array_search($own->param_name, \array_keys($storage->template_types ?? []), true);
                $modelType = $index !== false ? $templateParams[$index] ?? null : null;
            }
        }

        if (!$modelType instanceof Union) {
            return null;
        }

        $models = [];
        foreach ($modelType->getAtomicTypes() as $atomic) {
            // An intersection (`Base&Child`) may run the builder of any of its classes.
            if (!$atomic instanceof TNamedObject || $atomic->extra_types !== []
                || !ClassLineage::isA($codebase, $atomic->value, Model::class)
            ) {
                return null;
            }

            $models[$atomic->value] = $atomic->value;
        }

        return \array_values($models);
    }

    /**
     * Whether the model's own builder overrides the method or what it delegates to.
     *
     * The provider is not consulted for an override on a `Model::value()` call (`@mixin Builder<static>`), and a
     * declared `Builder<Model>` or a relation forward is typed as the base builder while the override runs. An
     * abstract base has no registered custom builder, but the registry still knows its `#[UseEloquentBuilder]`.
     *
     * @param class-string<Model> $model
     */
    private static function modelBuilderOverrides(Codebase $codebase, string $model, string $method): bool
    {
        $builder = ModelMetadataRegistry::for($model)->customBuilder ?? ModelMethodHandler::getBuilderClassForModel($model);

        return self::builderOverrides($codebase, $builder, self::DELEGATES[$method]);
    }

    /**
     * Whether the builder class declares one of the methods itself,.
     *
     * Not a comparison with `Builder`'s declaring ids: for `first()` Psalm resolves a subclass to the
     * `BuildsQueries` trait where `Builder` itself reports its own stub, so the two differ with no override.
     *
     * @param list<lowercase-string> $methods
     * @psalm-mutation-free
     */
    private static function builderOverrides(Codebase $codebase, string $builderClass, array $methods): bool
    {
        if ($builderClass === Builder::class) {
            return false;
        }

        try {
            $declaring = $codebase->classlike_storage_provider->get($builderClass)->declaring_method_ids;
        } catch (\InvalidArgumentException) {
            return true;
        }

        foreach ($methods as $method) {
            // The same method, too: `use BuildsQueries { first as value; }` declares `value` as `BuildsQueries::first`.
            $id = $declaring[$method] ?? null;
            if ($id !== null
                && ($id->method_name !== $method
                    || !\in_array(\strtolower($id->fq_class_name), self::STOCK_DECLARING_CLASSES, true))
            ) {
                return true;
            }
        }

        return false;
    }
}
