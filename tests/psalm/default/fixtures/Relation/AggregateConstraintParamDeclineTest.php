<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Models\CombiningModel;
use App\Models\Customer;
use App\Models\CustomRelationOwner;
use App\Models\DamageReport;
use App\Models\DocblockBuilderOwner;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/*
 * Aggregate constraint closures keep the stub's contract wherever the key or the receiver does not name exactly one
 * related builder: `mixed` for the Builder methods, the bare `Builder<Model>` for `Model::loadCount()`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1778
 */

function takes_mixed(mixed $_value): void {}

/** Laravel calls the relation by its name: a dot path, a `:columns` suffix and a malformed alias are runtime errors. */
function test_keys_that_are_not_a_relation_name(): void
{
    Customer::query()->withCount(['vehicles.workOrders' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount(['vehicles:id' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount(['vehicles:id as electric_count' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount(['vehicles  as electric_count' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount(['missingRelation' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount([' as electric_count' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
}

/** A closure under a numeric key or in a nested array is not a constraint of a named relation. */
function test_numeric_and_nested(): void
{
    Customer::query()->withCount([function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount(['vehicles' => ['workOrders' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]]);
}

/**
 * A spread or computed key anywhere in the literal declines the whole call.
 *
 * @param array<string, string> $extra
 */
function test_partly_dynamic_literal(array $extra, string $key): void
{
    Customer::query()->withCount([$key => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    Customer::query()->withCount([...$extra, 'vehicles' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
}

/** A MorphTo, a userland relation class and an unknown builder name no single related builder. */
function test_unproven_related_builder(): void
{
    DamageReport::query()->withCount(['reportable' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    CustomRelationOwner::query()->withCount(['swapped' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    DocblockBuilderOwner::query()->withCount(['children' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
}

/**
 * @template TModel of Model
 * @param Builder<TModel> $template
 */
function test_unproven_receivers(bool $flag, Customer|Supplier $either, Builder $template): void
{
    $builder = $flag ? Customer::query() : Supplier::query();
    $builder->withCount(['vehicles' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    $either->loadCount(['vehicles' => function ($q): void {
                                                          
        takes_mixed($q); \Psalm\Testing\assertType('Builder<Model>', $q);
    }]);
    $template->withCount(['vehicles' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
}

/**
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class CountOverridingBuilder extends Builder
{
    /** @inheritDoc */
    #[\Override]
    public function withCount($relations)
    {
        parent::withCount($relations);

        return $this;
    }
}

/**
 * A builder overriding the called method, or a method the eager-load gate checks, keeps its own contract.
 *
 * @param CountOverridingBuilder<Customer> $counting
 */
function test_overriding_builders(CountOverridingBuilder $counting, CombiningModel $combining): void
{
    $counting->withCount(['vehicles' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        takes_mixed($q); \Psalm\Testing\assertType('mixed', $q);
    }]);
    $combining->loadCount(['vehicles' => function ($q): void {
                                                          
        takes_mixed($q); \Psalm\Testing\assertType('Builder<Model>', $q);
    }]);
}

/** A by-reference param is valid for Laravel, a variadic one holds a list. */
function test_by_reference_and_variadic_params(): void
{
    Customer::query()->withCount(['vehicles' => function (VehicleBuilder &$q): void {
        takes_mixed($q);
    }]);
    Customer::query()->withCount(['vehicles' => function (...$q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                                   
        takes_mixed($q); \Psalm\Testing\assertType('array<array-key, mixed>', $q);
    }]);
}

/** A loop pass that widens the receiver to a union revokes the builder inferred on the first pass. */
function test_loop_widening(bool $flag, bool $other): void
{
    $builder = Customer::query();

    while ($flag) {
        $builder->withCount(['vehicles' => function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
            if ($q instanceof VehicleBuilder) {
                takes_mixed($q);
            }
        }]);

        $builder = $other ? Customer::query() : Supplier::query();
    }
}
?>
