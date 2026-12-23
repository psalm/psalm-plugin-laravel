<?php declare(strict_types=1);

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `Relation::__call()` looks for a Relation macro before it forwards to the builder, so the `byStatus` macro
 * (tests/Type/macro-fixtures.php) hides `WorkOrder::scopeByStatus()`.
 */
function relation_macro_wins_over_a_scope(Vehicle $vehicle): void
{
    $_ = $vehicle->workOrders()->byStatus('open');
                                            \Psalm\Testing\assertType('int', $_);
}

/** Laravel looks a macro up by its exact name; PHP finds the scope method case-insensitively. */
function macro_lookup_is_case_sensitive(Vehicle $vehicle): void
{
    $_ = $vehicle->workOrders()->BYSTATUS('open');
                                                                                                                      \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Relations\\HasMany<App\\Models\\WorkOrder, Vehicle>', $_);
}

/**
 * @param HasMany<Appointment, Customer> $relation
 */
function relation_macro_wins_over_a_custom_builder_method(HasMany $relation): void
{
    $_ = $relation->inThePast();
                                            \Psalm\Testing\assertType('int', $_);
}

function relation_macro_wins_over_a_builder_macro(Customer $customer): void
{
    $_ = $customer->vehicles()->relationOverBuilderMacro();
                                            \Psalm\Testing\assertType('int', $_);
}

/** PHP calls the real `Eloquent\Builder::getModel()`, so the `Query\Builder` macro of that name never runs. */
function real_builder_method_wins_over_a_query_builder_macro(Customer $customer): void
{
    $_ = $customer->vehicles()->getModel();
                                                \Psalm\Testing\assertType('Vehicle', $_);
}

/** `Builder::__call()` runs a global macro before a scope, so the `ofNames` macro hides `Customer::scopeOfNames()`. */
function builder_macro_wins_over_a_scope(Vehicle $vehicle): void
{
    $_ = $vehicle->customer()->ofNames('Ada');
                                            \Psalm\Testing\assertType('int', $_);
}

/**
 * The Builder macro lookup comes after the real Builder and Query\Builder methods, so an untyped macro named like the
 * fluent `Query\Builder::orHavingNotNull()` keeps that method's answer (see MethodForwardingHandler::resolveMacroOnRelation()).
 */
function fluent_query_builder_method_name_keeps_the_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->orHavingNotNull('created_at');
                                                                                                          \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Relations\\HasMany<Vehicle, Customer>', $_);
}

/** PHP calls `VehicleBuilder::countByMake()` without reaching `Builder::__call()`, where the macro lives. */
function custom_builder_method_wins_over_a_builder_macro(Customer $customer): void
{
    $_ = $customer->vehicles()->countByMake('Volvo');
                                                    \Psalm\Testing\assertType('int<0, max>', $_);
}
?>
