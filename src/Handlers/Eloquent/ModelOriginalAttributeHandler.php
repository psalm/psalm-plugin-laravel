<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node\Identifier;
use Psalm\Internal\Type\TypeExpander;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Rules\UnknownModelAttributeHandler;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Types `$model->getOriginal('key')` as what `$model->key` reads, or null: both run the stored value
 * through `transformModelValue()` (accessor or cast), and a key missing from the original attributes
 * reaches it as null. Stays `mixed` for a default, a relation, an aggregate, or a key Laravel resolves
 * differently ({@see UnknownModelAttributeHandler::isPlainOriginalKey()}), a read type that is `mixed`, and a
 * model overriding the read or snapshot path.
 *
 * Registered per concrete Model class by {@see ModelRegistrationHandler}.
 *
 * @internal
 */
final class ModelOriginalAttributeHandler
{
    public static function getReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if ($event->getMethodNameLowercase() !== 'getoriginal') {
            return null;
        }

        $args = $event->getCallArgs();

        if (\count($args) !== 1 || $args[0]->unpack || ($args[0]->name instanceof Identifier && $args[0]->name->name !== 'key')) {
            return null;
        }

        $source = $event->getSource();
        $keyType = $source->getNodeTypeProvider()->getType($args[0]->value);

        if (!$keyType instanceof Union || !$keyType->isSingleStringLiteral()) {
            return null;
        }

        $key = $keyType->getSingleStringLiteral()->value;

        if (!UnknownModelAttributeHandler::isPlainOriginalKey($key)) {
            return null;
        }

        $codebase = $source->getCodebase();
        /** @var class-string<Model> $modelClass */
        $modelClass = $event->getFqClasslikeName();

        // A declared PHP property shadows the attribute on a read.
        if (\property_exists($modelClass, $key)) {
            return null;
        }

        // An overridden read means the `@property` / accessor type describes that read, not the snapshot
        // (getOriginal runs `new static`, whose constructor may merge casts).
        if (
            UnknownModelAttributeHandler::overridesAttributeKeyMethod(
                $modelClass,
                'getoriginal',
                ['getattribute', 'getattributevalue', '__get', '__construct'],
                $codebase,
            )
        ) {
            return null;
        }

        $metadata = ModelMetadataRegistry::for($modelClass);

        if (
            !$metadata instanceof ModelMetadata
            || !$metadata->isComplete(ModelMetadata::SECTION_METHODS | ModelMetadata::SECTION_CASTS)
            || ModelAggregatePropertyHandler::isRelationMethod($codebase, $modelClass, $key)
            || ModelAggregatePropertyHandler::isAggregateAttribute($codebase, $modelClass, $key)
        ) {
            return null;
        }

        $storage = $codebase->classlike_storage_provider->get($modelClass);

        // Read precedence: `@property`, then an accessor, then the cast or schema column.
        $declared = $storage->pseudo_property_get_types['$' . $key] ?? $metadata->accessor($key)?->returnType;

        $type = $declared instanceof Union
            // Storage keeps `self` / `static` unresolved.
            ? TypeExpander::expandUnion($codebase, $declared, $modelClass, $modelClass, $storage->parent_class, final: true)
            : ModelPropertyHandler::resolveColumnType($codebase, $modelClass, $key);

        // `mixed|null` adds PossiblyNull* issues and teaches nothing beyond the stub's `mixed`.
        return $type instanceof Union && !$type->isMixed() ? Type::combineUnionTypes($type, Type::getNull()) : null;
    }
}
