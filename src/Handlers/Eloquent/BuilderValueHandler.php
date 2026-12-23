<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Psalm\Codebase;
use Psalm\Internal\Type\TypeExpander;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Types `Builder::value()` (`T|null`), `valueOrFail()` and `soleValue()` (`T`) as the `$model->column` read Laravel does
 * on the fetched model. A qualified, aliased or JSON column is no attribute name, so it stays `mixed`.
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
        if (!\in_array($method, ['value', 'valueorfail', 'solevalue'], true)) {
            return null;
        }

        $source = $event->getSource();
        $columnArg = ArgUtil::byNameOrPosition($event->getCallArgs(), 0, 'column');
        $columnType = $columnArg instanceof \PhpParser\Node\Arg ? $source->getNodeTypeProvider()->getType($columnArg->value) : null;
        if (!$columnType instanceof Union || !$columnType->isSingleStringLiteral()) {
            return null;
        }

        $model = ModelPropertyResolver::resolveQueriedModel($event);
        if ($model === null) {
            return null;
        }

        $type = self::attributeType($source->getCodebase(), $model, $columnType->getSingleStringLiteral()->value);

        return $method === 'value' && $type instanceof Union ? Type::combineUnionTypes($type, Type::getNull()) : $type;
    }

    /**
     * The type `$model->{$attribute}` reads: `@property`, then an accessor, then the cast or schema column.
     *
     * @param class-string<Model> $model
     */
    public static function attributeType(Codebase $codebase, string $model, string $attribute): ?Union
    {
        $storage = $codebase->classlike_storage_provider->get($model);
        $type = $storage->pseudo_property_get_types['$' . $attribute]
            ?? ModelMetadataRegistry::for($model)?->accessor($attribute)->returnType
            ?? ModelPropertyHandler::resolveColumnType($codebase, $model, $attribute);
        if (!$type instanceof Union || $type->isMixed() || $type->getTemplateTypes() !== []) {
            return null;
        }

        // Storage keeps relative class names. `static` is the model, but `self` and `parent` are relative to the class
        // that declares the accessor, which may be an ancestor: decline when the type depends on them.
        $expanded = TypeExpander::expandUnion($codebase, $type, $model, $model, $storage->parent_class, final: true);
        $withoutSelf = TypeExpander::expandUnion($codebase, $type, null, $model, null, final: true);

        return $expanded->getId() === $withoutSelf->getId() ? $expanded : null;
    }
}
