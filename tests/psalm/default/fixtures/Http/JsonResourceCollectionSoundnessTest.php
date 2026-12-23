<?php declare(strict_types=1);

// Calls whose collection() result the handler does not prove keep Laravel's declared type.

namespace App\Http\Resources\Soundness;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use function Psalm\Testing\assertType;

class UserResource extends JsonResource {}

class OtherResource extends JsonResource {}

/** `static::` and `self::` after `$this` is narrowed to a subclass with its own collection() or newCollection(). */
class BaseResource extends JsonResource
{
    public function narrowedStatic(mixed $items): void
    {
        if ($this instanceof OverridingChild) {
            $_viaStatic = static::collection($items);
            assertType('AnonymousResourceCollection<OtherResource>', $_viaStatic);
        }
    }

    public function narrowedSelf(mixed $items): void
    {
        if ($this instanceof DelegatingChild) {
            $_viaSelf = self::collection($items);
            assertType('AnonymousResourceCollection', $_viaSelf);
        }
    }

    /** `static::class` held in a variable after the narrowing. */
    public function narrowedClassString(mixed $items): void
    {
        if ($this instanceof DelegatingChild) {
            $resourceClass = static::class;
            $_viaClassString = $resourceClass::collection($items);
            assertType('AnonymousResourceCollection', $_viaClassString);
        }
    }

    public function selfClassOrThis(bool $flag, mixed $items): void
    {
        $_either = ($flag ? self::class : $this)::collection($items);
        assertType('AnonymousResourceCollection', $_either);
    }
}

final class OverridingChild extends BaseResource
{
    /** @return AnonymousResourceCollection<OtherResource> */
    public static function collection($resource)
    {
        return OtherResource::collection($resource);
    }
}

final class DelegatingChild extends BaseResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

/** @template T */
class PayloadResource extends BaseResource {}

/** Only a call that names its class is answered: instances, class strings, callables and dynamic names are not. */
function expressionReceivers(mixed $items, UserResource $resource, string $method): void
{
    $_viaArrow = $resource->collection($items);
    assertType('AnonymousResourceCollection<JsonResource>', $_viaArrow);
    $_viaInstance = $resource::collection($items);
    assertType('AnonymousResourceCollection', $_viaInstance);
    $resourceClass = UserResource::class;
    $_viaClassString = $resourceClass::collection($items);
    assertType('AnonymousResourceCollection', $_viaClassString);
    $collect = UserResource::collection(...);
    $_viaCallable = $collect($items);
    assertType('AnonymousResourceCollection', $_viaCallable);
    if ($method === 'collection') {
        $_viaDynamicName = UserResource::{$method}($items);
        assertType('AnonymousResourceCollection', $_viaDynamicName);
    }
}

/**
 * A template may stand for a subclass with its own newCollection(), or for a generic one (`PayloadResource<int>`)
 * whose type arguments the `new static($item)` elements do not get.
 *
 * @template T of BaseResource
 * @param T&DelegatingChild $delegating
 * @param class-string<T> $resourceClass
 */
function templateReceivers(mixed $items, BaseResource $delegating, string $resourceClass): void
{
    $_viaIntersection = $delegating::collection($items);
    assertType('AnonymousResourceCollection', $_viaIntersection);
    $_viaTemplate = $resourceClass::collection($items);
    assertType('AnonymousResourceCollection', $_viaTemplate);
}
?>
