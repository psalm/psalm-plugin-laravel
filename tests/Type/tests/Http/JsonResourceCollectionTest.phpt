--FILE--
<?php declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return AnonymousResourceCollection<UserResource> */
    public static function viaStatic(mixed $users): AnonymousResourceCollection
    {
        return static::collection($users);
    }

    /** @return AnonymousResourceCollection<self> */
    public static function viaSelf(mixed $users): AnonymousResourceCollection
    {
        return self::collection($users);
    }
}

class PostResource extends JsonResource {}

/** Inheritance checks of a JsonResource subclass stay on: this unset property is reported. */
final class LabelledResource extends JsonResource
{
    public string $label;
}

/** An override without a docblock that builds the collection by hand is clean. */
final class HandBuiltResource extends JsonResource
{
    public static function collection($resource)
    {
        return new AnonymousResourceCollection($resource, static::class);
    }
}

/** An override with a narrower docblock return may delegate to another resource. */
final class AdminResource extends JsonResource
{
    /** @return AnonymousResourceCollection<UserResource> */
    public static function collection($resource)
    {
        return UserResource::collection($resource);
    }
}

final class ChildResource extends PostResource
{
    public static function viaParent(mixed $items): void
    {
        $_viaParent = parent::collection($items);
        /** @psalm-check-type-exact $_viaParent = AnonymousResourceCollection<ChildResource> */
    }
}

/** A bare subclass stays valid: the template has a default. */
final class PlainCollection extends AnonymousResourceCollection {}

/** @extends AnonymousResourceCollection<PostResource> */
final class PostCollection extends AnonymousResourceCollection {}

/** @return AnonymousResourceCollection<UserResource> */
function index(mixed $users): AnonymousResourceCollection
{
    return UserResource::collection($users);
}

/** @return AnonymousResourceCollection<UserResource> */
function wrongResource(mixed $posts): AnonymousResourceCollection
{
    return PostResource::collection($posts);
}

/** @param class-string<UserResource> $resourceClass */
function inference(mixed $users, string $resourceClass, UserResource $resource): void
{
    $_direct = UserResource::collection($users);
    /** @psalm-check-type-exact $_direct = AnonymousResourceCollection<UserResource> */
    $_fromClassString = $resourceClass::collection($users);
    /** @psalm-check-type-exact $_fromClassString = AnonymousResourceCollection<UserResource> */
    $_fromInstance = $resource::collection($users);
    /** @psalm-check-type-exact $_fromInstance = AnonymousResourceCollection<UserResource> */
    $_bare = JsonResource::collection($users);
    /** @psalm-check-type-exact $_bare = AnonymousResourceCollection<JsonResource> */
    $_hand = HandBuiltResource::collection($users);
    /** @psalm-check-type-exact $_hand = AnonymousResourceCollection */
    $_fluent = $_direct->additional([]);
    /** @psalm-check-type-exact $_fluent = AnonymousResourceCollection<UserResource> */
}

function sealed(JsonResource $resource, AnonymousResourceCollection $collection): void
{
    $resource->undefinedMethod();
    $collection->undefinedMethod();
    $resource->undefinedProp;
    $collection->undefinedProp;
}
?>
--EXPECTF--
PropertyNotSetInConstructor on line %d: Property App\Http\Resources\LabelledResource::$label is not defined in constructor of App\Http\Resources\LabelledResource or in any methods called in the constructor
InvalidReturnType on line %d: The declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\UserResource>' for App\Http\Resources\wrongResource is incorrect, got 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\PostResource>'
InvalidReturnStatement on line %d: The inferred type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\PostResource>' does not match the declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\UserResource>' for App\Http\Resources\wrongResource
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\Resources\Json\JsonResource::undefinedmethod does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\Resources\Json\AnonymousResourceCollection::undefinedmethod does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property Illuminate\Http\Resources\Json\JsonResource::$undefinedProp is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property Illuminate\Http\Resources\Json\AnonymousResourceCollection::$undefinedProp is not defined
