--FILE--
<?php declare(strict_types=1);

// Gaps of JsonResourceCollectionHandler (decisions.md).

namespace App\Http\Resources\Gaps;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

class UserResource extends JsonResource {}

class OtherResource extends JsonResource {}

/** `static::collection()` in a non-final class is answered for the late static class `static`. */
class BaseResource extends JsonResource
{
    /** @return AnonymousResourceCollection<static> */
    public static function fromItems(mixed $items): AnonymousResourceCollection
    {
        return static::collection($items);
    }
}

/** At runtime its collection() holds OtherResource. */
final class DelegatingSubResource extends BaseResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

/** The answer in BaseResource checked BaseResource's newCollection(), not that of the subclass `static` becomes. */
function lateStaticDescendant(mixed $items): void
{
    $_collection = DelegatingSubResource::fromItems($items);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection<DelegatingSubResource> */
}

/** TResource is the class collection() maps items into: Laravel tests only the first item, and keeps the rest as they are. */
function heterogeneousItems(UserResource $user, OtherResource $other): void
{
    $_collection = UserResource::collection([$user, $other]);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection<UserResource> */
}

/** A hand-built collection binds nothing: the template default stands. */
function constructed(mixed $items): void
{
    $_built = new AnonymousResourceCollection($items, UserResource::class);
    /** @psalm-check-type-exact $_built = AnonymousResourceCollection<JsonResource> */
}

/** The stub re-declaration of AnonymousResourceCollection disables Psalm's checks on its subclasses: no issue. */
final class UserCollection extends AnonymousResourceCollection
{
    public string $label;
}

/** Control: the same class under the unstubbed parent reports the unset properties. */
final class ControlCollection extends ResourceCollection
{
    public string $label;
}
?>
--EXPECTF--
PropertyNotSetInConstructor on line %d: Property App\Http\Resources\Gaps\ControlCollection::$collects is not defined in constructor of App\Http\Resources\Gaps\ControlCollection or in any methods called in the constructor
PropertyNotSetInConstructor on line %d: Property App\Http\Resources\Gaps\ControlCollection::$label is not defined in constructor of App\Http\Resources\Gaps\ControlCollection or in any methods called in the constructor
