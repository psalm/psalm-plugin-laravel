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
        $result = null;

        foreach ($models as $model) {
            // The model's own builder may override the method: the provider is not consulted for that on a
            // `Model::value()` call (`@mixin Builder<static>`), and a declared `Builder<Model>` or a relation
            // forward is typed as the base builder while the override runs. An abstract base has no registered
            // custom builder, but the registry still knows its `#[UseEloquentBuilder]`.
            $metadata = ModelMetadataRegistry::for($model);
            $builderClass = $metadata->customBuilder ?? ModelMethodHandler::getBuilderClassForModel($model);
            if (self::builderOverrides($codebase, $builderClass, $method)) {
                return null;
            }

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
            if (!$atomic instanceof TNamedObject || !ClassLineage::isA($codebase, $atomic->value, Model::class)) {
                return null;
            }

            $models[$atomic->value] = $atomic->value;
        }

        return \array_values($models);
    }

    /**
     * Whether the builder class redeclares the method below {@see Builder}.
     *
     * @psalm-mutation-free
     */
    private static function builderOverrides(Codebase $codebase, string $builderClass, string $method): bool
    {
        if ($builderClass === Builder::class) {
            return false;
        }

        try {
            $custom = $codebase->classlike_storage_provider->get($builderClass)->declaring_method_ids[$method] ?? null;
            $base = $codebase->classlike_storage_provider->get(Builder::class)->declaring_method_ids[$method] ?? null;
        } catch (\InvalidArgumentException) {
            return true;
        }

        return \strtolower((string) ($custom ?? '')) !== \strtolower((string) ($base ?? ''));
    }
}
