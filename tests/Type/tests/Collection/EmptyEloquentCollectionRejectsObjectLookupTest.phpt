--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;

function contains_object_on_empty_eloquent_collection(): bool
{
    $customers = new Collection();

    return $customers->contains(new \stdClass());
}
--EXPECTF--
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Eloquent\Collection::contains expects Illuminate\Contracts\Auth\Authenticatable|Illuminate\Database\Eloquent\Model|array-key|callable[impure](never, never):bool, but stdClass provided
