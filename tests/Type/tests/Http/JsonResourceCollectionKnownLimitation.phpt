--FILE--
<?php declare(strict_types=1);

// Gaps of JsonResourceCollectionHandler (decisions.md).

namespace App\Http\Resources\Gaps;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

class UserResource extends JsonResource {}

/**
 * A `class-string<T>` receiver answers with the bound of T, not T itself: the handler sees the called class name.
 *
 * @template T of UserResource
 * @param class-string<T> $resourceClass
 * @return AnonymousResourceCollection<T>
 */
function boundOnly(mixed $items, string $resourceClass): AnonymousResourceCollection
{
    return $resourceClass::collection($items);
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
InvalidReturnType on line %d: The declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<T:fn-app\http\resources\gaps\boundonly as App\Http\Resources\Gaps\UserResource>' for App\Http\Resources\Gaps\boundOnly is incorrect, got 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\Gaps\UserResource>'
InvalidReturnStatement on line %d: The inferred type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\Gaps\UserResource>' does not match the declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<T:fn-app\http\resources\gaps\boundonly as App\Http\Resources\Gaps\UserResource>' for App\Http\Resources\Gaps\boundOnly
PropertyNotSetInConstructor on line %d: Property App\Http\Resources\Gaps\ControlCollection::$collects is not defined in constructor of App\Http\Resources\Gaps\ControlCollection or in any methods called in the constructor
PropertyNotSetInConstructor on line %d: Property App\Http\Resources\Gaps\ControlCollection::$label is not defined in constructor of App\Http\Resources\Gaps\ControlCollection or in any methods called in the constructor
