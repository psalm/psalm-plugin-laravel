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
    public string $label; // error: PropertyNotSetInConstructor "Property App\Http\Resources\LabelledResource::$label is not defined in constructor of App\Http\Resources\LabelledResource or in any methods called in the constructor"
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
                                                                                                \Psalm\Testing\assertType('AnonymousResourceCollection<ChildResource>', $_viaParent);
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

/** @return AnonymousResourceCollection<UserResource> */ // error: InvalidReturnType "The declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\UserResource>' for App\Http\Resources\wrongResource is incorrect, got 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\PostResource>'"
function wrongResource(mixed $posts): AnonymousResourceCollection
{
    return PostResource::collection($posts); // error: InvalidReturnStatement "The inferred type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\PostResource>' does not match the declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\UserResource>' for App\Http\Resources\wrongResource"
}

\class_alias(UserResource::class, 'App\Http\Resources\LegacyUserResource');

function inference(mixed $users): void
{
    $_direct = UserResource::collection($users);
                                                                                       
    $_inherited = ChildResource::collection($users); \Psalm\Testing\assertType('AnonymousResourceCollection<UserResource>', $_direct);
                                                                                           
    $_aliased = LegacyUserResource::collection($users); \Psalm\Testing\assertType('AnonymousResourceCollection<ChildResource>', $_inherited);
                                                                                        
    $_bare = JsonResource::collection($users); \Psalm\Testing\assertType('AnonymousResourceCollection<UserResource>', $_aliased);
                                                                                     
    $_hand = HandBuiltResource::collection($users); \Psalm\Testing\assertType('AnonymousResourceCollection<JsonResource>', $_bare);
                                                                       
    $_fluent = $_direct->additional([]); \Psalm\Testing\assertType('AnonymousResourceCollection', $_hand);
                                                                                        \Psalm\Testing\assertType('AnonymousResourceCollection<UserResource>', $_fluent);
}

function sealed(JsonResource $resource, AnonymousResourceCollection $collection): void
{
    $resource->undefinedMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Http\Resources\Json\JsonResource::undefinedmethod does not exist"
    $collection->undefinedMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Http\Resources\Json\AnonymousResourceCollection::undefinedmethod does not exist"
    $resource->undefinedProp; // error: UndefinedMagicPropertyFetch "Magic instance property Illuminate\Http\Resources\Json\JsonResource::$undefinedProp is not defined"
    $collection->undefinedProp; // error: UndefinedMagicPropertyFetch "Magic instance property Illuminate\Http\Resources\Json\AnonymousResourceCollection::$undefinedProp is not defined"
}
?>
