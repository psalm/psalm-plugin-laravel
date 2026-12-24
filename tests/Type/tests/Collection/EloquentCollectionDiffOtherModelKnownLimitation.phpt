--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Known limitation (see the `diff()` docblock in stubs/common/Database/Eloquent/Collection.phpstub): both
 * methods match by primary key only, so `Vehicle#1` removes or keeps `Customer#1`, although the two are
 * unrelated. Nothing is reported, because no stub form accepts a plain model for pivot-carrying items and
 * still rejects another model.
 *
 * @param EloquentCollection<int, Customer> $customers
 * @param EloquentCollection<int, Vehicle> $vehicles
 */
function compares_with_another_model(EloquentCollection $customers, EloquentCollection $vehicles): void
{
    $_ = $customers->diff($vehicles);
    $_ = $customers->intersect($vehicles);
}
--EXPECTF--
