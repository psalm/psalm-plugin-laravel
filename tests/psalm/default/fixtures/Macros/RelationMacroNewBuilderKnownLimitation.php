<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Known limitation: `newBuilderMacro` is declared `Builder` and returns ANOTHER builder
 * (`$this->getModel()->newQuery()`), so at runtime the relation hands that builder back. A declared type cannot
 * tell the two apart. See the caveat on MethodForwardingHandler::resolveMacroOnRelation().
 */
function builder_macro_returning_a_new_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->newBuilderMacro();
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}
?>
