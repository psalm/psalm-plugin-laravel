<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A macro declared `static` is the receiver relation, whichever class hosts it. */
function builder_macro_declared_static(Customer $customer): void
{
    $_ = $customer->vehicles()->staticBuilderMacro('created_at');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

function relation_macro_declared_static(Customer $customer): void
{
    $_ = $customer->vehicles()->staticRelationMacro('created_at');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}
?>
