--FILE--
<?php declare(strict_types=1);

namespace App\Http\Resources\Dispatch;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource {}

/** `parent::collection()` from a direct JsonResource subclass, in its own override and in a wrapper. */
final class DirectOverride extends JsonResource
{
    /** @return AnonymousResourceCollection<self> */
    public static function collection($resource)
    {
        return parent::collection($resource);
    }
}

final class DirectWrapper extends JsonResource
{
    /** @return AnonymousResourceCollection<self> */
    public static function fromItems(mixed $items): AnonymousResourceCollection
    {
        return parent::collection($items);
    }
}

/** `static::`, `self::`, `parent::` and `$this::` forward the late static class to collection(). */
class LateResource extends JsonResource
{
    /** @return AnonymousResourceCollection<static> */
    public static function viaStatic(mixed $items): AnonymousResourceCollection
    {
        return static::collection($items);
    }

    /** @return AnonymousResourceCollection<static> */
    public static function viaSelf(mixed $items): AnonymousResourceCollection
    {
        return self::collection($items);
    }

    /** @return AnonymousResourceCollection<static> */
    public function viaThis(mixed $items): AnonymousResourceCollection
    {
        return $this::collection($items);
    }
}

class LateChild extends LateResource
{
    /** @return AnonymousResourceCollection<static> */
    public static function viaParent(mixed $items): AnonymousResourceCollection
    {
        return parent::collection($items);
    }
}

function lateStatic(mixed $items, LateChild $child): void
{
    $_viaStatic = LateChild::viaStatic($items);
    /** @psalm-check-type-exact $_viaStatic = AnonymousResourceCollection<LateChild> */
    $_viaThis = $child->viaThis($items);
    /** @psalm-check-type-exact $_viaThis = AnonymousResourceCollection<LateChild> */
}

/** A first-class callable of collection() returns the collection of its receiver. */
function firstClassCallable(mixed $items, UserResource $resource): void
{
    $fromClass = UserResource::collection(...);
    $_fromClass = $fromClass($items);
    /** @psalm-check-type-exact $_fromClass = AnonymousResourceCollection<UserResource> */
    $fromInstance = $resource->collection(...);
    $_fromInstance = $fromInstance($items);
    /** @psalm-check-type-exact $_fromInstance = AnonymousResourceCollection<UserResource> */
}

/** @template T */
class GenericResource extends JsonResource {}

/**
 * A generic receiver keeps its type arguments.
 *
 * @param GenericResource<int> $resource
 * @param class-string<GenericResource<int>> $resourceClass
 */
function genericReceiver(mixed $items, GenericResource $resource, string $resourceClass): void
{
    $_viaInstance = $resource::collection($items);
    /** @psalm-check-type-exact $_viaInstance = AnonymousResourceCollection<GenericResource<int>> */
    $_viaArrow = $resource->collection($items);
    /** @psalm-check-type-exact $_viaArrow = AnonymousResourceCollection<GenericResource<int>> */
    $_viaClassString = $resourceClass::collection($items);
    /** @psalm-check-type-exact $_viaClassString = AnonymousResourceCollection<GenericResource<int>> */
}

/**
 * A template receiver keeps the template.
 *
 * @template T of UserResource
 * @param class-string<T> $resourceClass
 * @return AnonymousResourceCollection<T>
 */
function templateClassString(mixed $items, string $resourceClass): AnonymousResourceCollection
{
    return $resourceClass::collection($items);
}

/**
 * @template T of UserResource
 * @param T $resource
 * @return AnonymousResourceCollection<T>
 */
function templateInstance(mixed $items, UserResource $resource): AnonymousResourceCollection
{
    return $resource::collection($items);
}

/** A newCollection() that is not Laravel's own may build any collection: collection() keeps Laravel's type. */
class OtherResource extends JsonResource {}

class DelegatingResource extends JsonResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

final class DelegatingChild extends DelegatingResource {}

function delegatedNewCollection(mixed $items): void
{
    $_delegating = DelegatingResource::collection($items);
    /** @psalm-check-type-exact $_delegating = AnonymousResourceCollection */
    $_delegatingChild = DelegatingChild::collection($items);
    /** @psalm-check-type-exact $_delegatingChild = AnonymousResourceCollection */
    $fromCallable = DelegatingResource::collection(...);
    $_fromCallable = $fromCallable($items);
    /** @psalm-check-type-exact $_fromCallable = AnonymousResourceCollection */
}
?>
--EXPECTF--
