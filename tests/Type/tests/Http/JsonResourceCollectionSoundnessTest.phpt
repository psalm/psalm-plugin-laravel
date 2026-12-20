--FILE--
<?php declare(strict_types=1);

// Receivers whose collection() result the handler cannot prove keep Laravel's declared type.

namespace App\Http\Resources\Soundness;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource {}

class PostResource extends JsonResource {}

class OtherResource extends JsonResource {}

/** At runtime its collection() holds OtherResource. */
class DelegatingResource extends JsonResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

/** `static::` and `self::` after `$this` is narrowed to a subclass with its own collection() or newCollection(). */
class BaseResource extends JsonResource
{
    public function narrowedStatic(mixed $items): void
    {
        if ($this instanceof OverridingChild) {
            $_viaStatic = static::collection($items);
            /** @psalm-check-type-exact $_viaStatic = AnonymousResourceCollection<OtherResource> */
        }
    }

    public function narrowedSelf(mixed $items): void
    {
        if ($this instanceof DelegatingChild) {
            $_viaSelf = self::collection($items);
            /** @psalm-check-type-exact $_viaSelf = AnonymousResourceCollection */
        }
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

/** A first-class callable whose receiver is not one known class keeps Laravel's closure. */
function callableOfUnion(bool $flag, UserResource $user, PostResource $post, mixed $items): void
{
    $collect = ($flag ? $user : \get_class($post))::collection(...);
    $_collection = $collect($items);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection */
}

/**
 * A template bound by several classes is not one known class.
 *
 * @template T of UserResource|DelegatingResource
 * @param class-string<T> $resourceClass
 */
function unionBound(mixed $items, string $resourceClass): void
{
    $_collection = $resourceClass::collection($items);
    /** @psalm-trace $_collection */
    $collect = $resourceClass::collection(...);
    $_fromCallable = $collect($items);
    /** @psalm-trace $_fromCallable */
}

/**
 * A `class-string<T>` narrowed to a subclass with its own newCollection() is no longer T's bound.
 *
 * @template T of BaseResource
 * @param class-string<T> $resourceClass
 */
function narrowedTemplate(mixed $items, string $resourceClass): void
{
    if (\is_a($resourceClass, DelegatingChild::class, true)) {
        $collect = $resourceClass::collection(...);
        $_narrowed = $collect($items);
        /** @psalm-trace $_narrowed */
    }
}

interface Marker {}

/** A receiver atomic that names no single class (a template bound by an intersection) blocks the whole answer. */
class MarkedResource extends JsonResource
{
    /**
     * @template T of MarkedResource&Marker
     * @param class-string<T> $resourceClass
     */
    public function thisOrTemplate(bool $flag, mixed $items, string $resourceClass): void
    {
        $_mixed = ($flag ? $this : $resourceClass)::collection($items);
        /** @psalm-trace $_mixed */
    }
}

final class MarkedChild extends MarkedResource implements Marker {}

final class MarkedDelegatingChild extends MarkedResource implements Marker
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

/** `static::class` held in a variable keeps the late static class. */
class LateClassStringResource extends JsonResource
{
    /** @return AnonymousResourceCollection<static> */
    public static function viaClassString(mixed $items): AnonymousResourceCollection
    {
        $resourceClass = static::class;

        return $resourceClass::collection($items);
    }
}

/** @template T */
class PayloadResource extends JsonResource {}

/**
 * The elements are `new static($item)`: the receiver's type arguments do not reach them.
 *
 * @param PayloadResource<int> $intResource
 * @param PayloadResource<string> $stringResource
 */
function typeArguments(PayloadResource $intResource, PayloadResource $stringResource): void
{
    $_collection = $intResource::collection([$stringResource]);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection<PayloadResource> */
}
?>
--EXPECTF--
Trace on line %d: $_collection: Illuminate\Http\Resources\Json\AnonymousResourceCollection
Trace on line %d: $_fromCallable: Illuminate\Http\Resources\Json\AnonymousResourceCollection
Trace on line %d: $_narrowed: Illuminate\Http\Resources\Json\AnonymousResourceCollection
Trace on line %d: $_mixed: Illuminate\Http\Resources\Json\AnonymousResourceCollection
