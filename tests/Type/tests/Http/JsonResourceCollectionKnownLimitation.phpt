--FILE--
<?php declare(strict_types=1);

// A collection() override that builds `new AnonymousResourceCollection(...)` itself infers the template default,
// so the inherited AnonymousResourceCollection<static> return reports. Override newCollection() instead.

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

final class ManualResource extends JsonResource
{
    public static function collection($resource)
    {
        return new AnonymousResourceCollection($resource, static::class);
    }
}

final class HookedResource extends JsonResource
{
    protected static function newCollection($resource)
    {
        return new AnonymousResourceCollection($resource, static::class);
    }
}
?>
--EXPECTF--
MoreSpecificReturnType on line %d: The declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\ManualResource>' for App\Http\Resources\ManualResource::collection is more specific than the inferred return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<Illuminate\Http\Resources\Json\JsonResource>'
LessSpecificReturnStatement on line %d: The type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<Illuminate\Http\Resources\Json\JsonResource>' is more general than the declared return type 'Illuminate\Http\Resources\Json\AnonymousResourceCollection<App\Http\Resources\ManualResource>' for App\Http\Resources\ManualResource::collection
