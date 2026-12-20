--FILE--
<?php declare(strict_types=1);

// Gaps of JsonResourceCollectionHandler (decisions.md).

namespace App\Http\Resources\Gaps;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

class UserResource extends JsonResource {}

class OtherResource extends JsonResource {}

class BaseResource extends JsonResource {}

/** At runtime this subclass's collection() holds OtherResource. */
final class DelegatingSubResource extends BaseResource
{
    protected static function newCollection($resource)
    {
        return OtherResource::collection($resource);
    }
}

/** A receiver typed as the base class does not see a descendant's newCollection() or collection() override. */
function descendantOverride(mixed $items, BaseResource $resource): void
{
    $_collection = $resource::collection($items);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection<BaseResource> */
}

/**
 * An instance typed by a template gives the template's bound, not the template: an instance's template may stand
 * for a parameterized type (`R<int>`), whose type arguments the `new static($item)` elements do not get.
 *
 * @template T of UserResource
 * @param T $resource
 */
function instanceTemplate(mixed $items, UserResource $resource): void
{
    $_collection = $resource::collection($items);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection<UserResource> */
}

/** A receiver of several classes keeps Laravel's type, even when each class alone would be answered. */
function unionReceiver(mixed $items, UserResource|OtherResource $resource): void
{
    $_collection = $resource::collection($items);
    /** @psalm-check-type-exact $_collection = AnonymousResourceCollection */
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
