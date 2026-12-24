--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;

/** A call the relation types is still checked against the macro's own parameters. */
function macro_arguments_are_checked(Customer $customer): void
{
    $customer->vehicles()->fluentBuilderMacro();
    $customer->vehicles()->fluentBuilderMacro(1);
    $customer->vehicles()->whereFluentBuilderMacro();
    $customer->vehicles()->fluentRelationMacro();
    $customer->vehicles()->fluentQueryMacro();
}
?>
--EXPECTF--
TooFewArguments on line %d: Too few arguments for Illuminate\Database\Eloquent\Relations\HasMany::fluentbuildermacro - expecting column to be passed
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Eloquent\Relations\HasMany::fluentbuildermacro expects string, but 1 provided
TooFewArguments on line %d: Too few arguments for Illuminate\Database\Eloquent\Relations\HasMany::wherefluentbuildermacro - expecting column to be passed
TooFewArguments on line %d: Too few arguments for Illuminate\Database\Eloquent\Relations\HasMany::fluentrelationmacro - expecting column to be passed
TooFewArguments on line %d: Too few arguments for Illuminate\Database\Eloquent\Relations\HasMany::fluentquerymacro - expecting column to be passed
