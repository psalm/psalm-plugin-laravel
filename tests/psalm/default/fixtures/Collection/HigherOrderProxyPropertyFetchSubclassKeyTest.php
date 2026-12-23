<?php
// psalm-tester: requires laravel/framework >=13.31.0
declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Enumerable;

/** @extends EloquentCollection<int, Customer> */
final class PropFetchCustomers extends EloquentCollection {}

/**
 * A non-generic subclass resolves its proxy from the vendor trait annotation: the mapping goes over
 * `Enumerable`, keyed from the proxy's TCollection. Laravel 12.27-13.30's
 * annotation has no TCollection, so the key is `array-key` there (see HigherOrderProxySubclassKeyTest).
 */
function propFetchNonGenericSubclass(PropFetchCustomers $sub): void
{
    $_map = $sub->map->id;
                                                                  
    $_sum = $sub->sum->id; \Psalm\Testing\assertType('Enumerable<int, string>', $_map);
                                                    
    $_max = $sub->max->id; \Psalm\Testing\assertType('float|int', $_sum);
                                                       \Psalm\Testing\assertType('null|string', $_max);
}
?>
