<?php declare(strict_types=1);

use App\Models\Customer;

/** A call the relation types is still checked against the macro's own parameters. */
function macro_arguments_are_checked(Customer $customer): void
{
    $customer->vehicles()->fluentBuilderMacro(); // error: TooFewArguments "Too few arguments for fluentBuilderMacro - expecting column to be passed"
    $customer->vehicles()->fluentBuilderMacro(1); // error: InvalidArgument "Argument 1 of fluentBuilderMacro expects string, but 1 provided"
    $customer->vehicles()->whereFluentBuilderMacro(); // error: TooFewArguments "Too few arguments for whereFluentBuilderMacro - expecting column to be passed"
    $customer->vehicles()->fluentRelationMacro(); // error: TooFewArguments "Too few arguments for fluentRelationMacro - expecting column to be passed"
    $customer->vehicles()->fluentQueryMacro(); // error: TooFewArguments "Too few arguments for fluentQueryMacro - expecting column to be passed"
}
?>
