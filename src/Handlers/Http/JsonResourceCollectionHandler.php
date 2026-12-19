<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Http;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * `UserResource::collection($users)` is `AnonymousResourceCollection<UserResource>`, the called class bound to the
 * stub template.
 *
 * A handler and not a `@return AnonymousResourceCollection<static>` stub: re-declaring `JsonResource` in a stub marks
 * it non-user-defined, and Psalm then skips every inheritance check (method signature, return type, uninitialised
 * property) of all its subclasses. Psalm asks the DECLARING class's provider with the called class, so registering
 * `JsonResource` covers every subclass that inherits `collection()`; an override is never answered. The answer is a
 * plain generic, never `&static`: the collection holds `new static` resources, not a collection of `static`.
 * Rationale and known gaps: decisions.md.
 *
 * @internal
 */
final class JsonResourceCollectionHandler implements MethodReturnTypeProviderInterface
{
    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [JsonResource::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        // Registered per class, so Psalm offers this provider every method inherited from JsonResource.
        if ($event->getMethodNameLowercase() !== 'collection') {
            return null;
        }

        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        if (!ClassLineage::isA($event->getSource()->getCodebase(), $class, JsonResource::class)) {
            return null;
        }

        return new Union([
            new TGenericObject(AnonymousResourceCollection::class, [new Union([new TNamedObject($class)])]),
        ]);
    }
}
