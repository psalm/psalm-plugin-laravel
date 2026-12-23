<?php declare(strict_types=1);

namespace App\Http\Resources\Dispatch;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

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

/** `static::`, `self::` and `parent::` forward the late static class to collection(). */
class LateResource extends JsonResource
{
    /** @return AnonymousResourceCollection<static> */
    public static function viaStatic(mixed $items): AnonymousResourceCollection
    {
        return static::collection($items);
    }

    /** @return AnonymousResourceCollection<static> */
    public function viaSelf(mixed $items): AnonymousResourceCollection
    {
        return self::collection($items);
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
                                                                                       
    $_viaSelf = $child->viaSelf($items); \Psalm\Testing\assertType('AnonymousResourceCollection<LateChild>', $_viaStatic);
                                                                                      \Psalm\Testing\assertType('AnonymousResourceCollection<LateChild>', $_viaSelf);
}

/** A newCollection() that is not Laravel's own may build any collection: collection() keeps Laravel's type. */
class OtherResource extends JsonResource {}

class DelegatingResource extends JsonResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }

    public static function viaStatic(mixed $items): void
    {
        $_viaStatic = static::collection($items);
                                                                                 \Psalm\Testing\assertType('AnonymousResourceCollection', $_viaStatic);
    }
}

final class DelegatingChild extends DelegatingResource
{
    public static function viaParent(mixed $items): void
    {
        $_viaParent = parent::collection($items);
                                                                                 \Psalm\Testing\assertType('AnonymousResourceCollection', $_viaParent);
    }
}

function delegatedNewCollection(mixed $items): void
{
    $_delegating = DelegatingResource::collection($items);
                                                                             
    $_delegatingChild = DelegatingChild::collection($items); \Psalm\Testing\assertType('AnonymousResourceCollection', $_delegating);
                                                                                   \Psalm\Testing\assertType('AnonymousResourceCollection', $_delegatingChild);
}
?>
