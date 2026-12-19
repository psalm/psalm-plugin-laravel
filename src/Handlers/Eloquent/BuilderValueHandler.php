<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Psalm\Codebase;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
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
            // A custom builder overriding the method reaches here only through `Model::value()`'s
            // `@mixin Builder<static>` leg, which would otherwise skip the override.
            if (self::builderOverrides($codebase, ModelMethodHandler::getBuilderClassForModel($model), $method)) {
                return null;
            }

            $attribute = $column;
            $dot = \strrpos($column, '.');
            if ($dot !== false) {
                if (ModelMetadataRegistry::for($model)?->table !== \substr($column, 0, $dot)) {
                    return null;
                }

                $attribute = \substr($column, $dot + 1);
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
     * @return non-empty-list<class-string<Model>>|null
     * @psalm-mutation-free
     */
    private static function receiverModels(MethodReturnTypeProviderEvent $event, Codebase $codebase): ?array
    {
        $templateParams = $event->getTemplateTypeParameters();

        // A non-generic custom builder (`@extends Builder<Invoice>`) has no template params: bind its model from the
        // called class, never from the call's LHS expression, which in a union of receivers describes every leg.
        if ($templateParams === null) {
            $model = ModelPropertyResolver::extractModelFromLhsBuilderExtends(
                new Union([new TNamedObject($event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName())]),
                $codebase,
            );

            return $model === null ? null : [$model];
        }

        $models = [];
        foreach ($templateParams[0]->getAtomicTypes() as $atomic) {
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
