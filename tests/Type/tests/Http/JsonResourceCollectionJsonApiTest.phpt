--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.45.0');
--FILE--
<?php declare(strict_types=1);

// JsonApiResource (Laravel 12.45.0+) overrides newCollection() with its own AnonymousResourceCollection subclass,
// still built from static::class, so collection() keeps the resource type.

namespace App\Http\Resources\JsonApi;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

final class PostResource extends JsonApiResource {}

function jsonApi(mixed $items): void
{
    $_posts = PostResource::collection($items);
    /** @psalm-check-type-exact $_posts = AnonymousResourceCollection<PostResource> */
}
?>
--EXPECTF--
