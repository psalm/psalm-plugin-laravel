--FILE--
<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Builders\WorkOrderBuilder;
use App\Collections\ChainOverridingCollection;
use App\Models\Customer;
use App\Models\LoadOverridingModel;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\WrappedModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/*
 * The constraint closure of a relation aggregate (`withCount()`, `withSum()`, ..., `loadCount()`, ...) receives the
 * related model's builder: Laravel runs `Builder::withAggregate()`, which builds the relation's existence query on
 * `$relation->getRelated()->newQuery()` and applies the constraint through `callScope()`. An untyped `$q` becomes
 * that builder (the custom one when the related model has one); a declared type is checked against it.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1778
 */

/** Reveals the argument's type in the InvalidArgument message where a closure body is an expression. */
function takesInt(int $value): never
{
    throw new \LogicException((string) $value);
}

function test_builder_with_count(): void
{
    Customer::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_builder_with_sum(): void
{
    Customer::query()->withSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_builder_with_max(): void
{
    Customer::query()->withMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_builder_with_min(): void
{
    Customer::query()->withMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_builder_with_avg(): void
{
    Customer::query()->withAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_builder_with_exists(): void
{
    Customer::query()->withExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_builder_with_aggregate(): void
{
    Customer::query()->withAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

/** A static call forwards to the model's builder. */
function test_static_receiver(): void
{
    Customer::withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_static_receiver_with_column(): void
{
    Customer::withSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** A Relation receiver forwards to its related model's builder, whose relations the keys name. */
function test_relation_receiver(Customer $customer): void
{
    $customer->vehicles()->withCount(['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = WorkOrderBuilder<WorkOrder> */
        $q->whereCompleted();
    }]);
}

function test_custom_builder_receiver(): void
{
    Vehicle::query()->withCount(['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = WorkOrderBuilder<WorkOrder> */
        $q->whereCompleted();
    }]);
}

/** A related model without a custom builder gets the base builder of that model. */
function test_plain_builder_slot(): void
{
    Supplier::query()->withCount(['parts' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Part> */
        $q->where('name', 'x');
    }]);
}

/** ` as alias` (case-insensitive) names the relation before it. */
function test_alias_key(): void
{
    Customer::query()->withCount(['vehicles as electric_count' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_upper_case_alias_key(): void
{
    Customer::query()->withSum(['vehicles AS year_total' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** A dot in the alias stays in the alias: the relation is still the first segment. */
function test_dotted_alias(): void
{
    Customer::query()->withCount(['vehicles as electric.count' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

/** Plain names and an alias of the same relation beside the closure do not disturb it. */
function test_mixed_entries(): void
{
    Customer::query()->withCount(['vehicles', 'workOrders', 'vehicles as electric_count' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }, 'vehicles:id']);
}

/**
 * A repeated relation is not declined: the closure at the string key comes first in its `combineConstraints()` chain
 * (the plain names add constraints that return null), so it always receives the builder.
 */
function test_repeated_relation(): void
{
    Customer::query()->withCount(['vehicles', 'vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }, 'vehicles:id']);
}

function test_named_relations_argument(): void
{
    Customer::query()->withCount(relations: ['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_named_relation_argument(): void
{
    Customer::query()->withSum(column: 'year', relation: ['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

/** `withCount()` reads `func_get_args()` only for a string: extra arguments after an array are ignored. */
function test_extra_argument_after_array(): void
{
    Customer::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'workOrders');
}

function test_model_load_count(Customer $customer): void
{
    $customer->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_model_load_sum(Customer $customer): void
{
    $customer->loadSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_model_load_max(Customer $customer): void
{
    $customer->loadMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_model_load_min(Customer $customer): void
{
    $customer->loadMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_model_load_avg(Customer $customer): void
{
    $customer->loadAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

function test_model_load_exists(Customer $customer): void
{
    $customer->loadExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_model_load_aggregate(Customer $customer): void
{
    $customer->loadAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_count(Collection $customers): void
{
    $customers->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_sum(Collection $customers): void
{
    $customers->loadSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_max(Collection $customers): void
{
    $customers->loadMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_min(Collection $customers): void
{
    $customers->loadMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_avg(Collection $customers): void
{
    $customers->loadAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_exists(Collection $customers): void
{
    $customers->loadExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

/** @param Collection<int, Customer> $customers */
function test_collection_load_aggregate(Collection $customers): void
{
    $customers->loadAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

/**
 * Overrides off the aggregate path (`loadMissingRelation()`, `load()`, `with()`/`whereHas()`) keep the slot typed.
 *
 * @param ChainOverridingCollection<int, Customer> $customers
 */
function test_collection_overriding_other_methods(ChainOverridingCollection $customers): void
{
    $customers->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_model_overriding_load(LoadOverridingModel $model): void
{
    $model->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_builder_overriding_with(): void
{
    WrappedModel::query()->withCount(['parts' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Part> */
        $q->where('name', 'x');
    }]);
}

/**
 * `whereKey()` only runs on the query `Collection::loadAggregate()` builds: a Builder receiver overriding it keeps the
 * typed slot.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class WhereKeyOverridingBuilder extends Builder
{
    /** @inheritDoc */
    #[\Override]
    public function whereKey($id)
    {
        parent::whereKey($id);

        return $this;
    }
}

/** @param WhereKeyOverridingBuilder<Customer> $builder */
function test_builder_overriding_where_key(WhereKeyOverridingBuilder $builder): void
{
    $builder->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

/** Inside a model, `$this` is the receiver. */
class CustomerWithAggregates extends Customer
{
    public function loadElectricCount(): void
    {
        $this->loadCount(['vehicles' => function ($q): void {
            /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
            $q->whereElectric();
        }]);
    }
}

function test_arrow_function(): void
{
    Customer::query()->withCount(['vehicles' => fn ($q) => takesInt($q)]);
}

/**
 * A compatible declared type is kept: the base builder, the custom builder.
 *
 * @param Collection<int, Customer> $customers
 */
function test_typed_compatible_kept(Customer $customer, Collection $customers): void
{
    Customer::query()->withCount(['vehicles' => function (Builder $q): void {
        $q->where('year', 2020);
    }]);
    Customer::query()->withCount(['vehicles' => function (VehicleBuilder $q): void {
        $q->whereElectric();
    }]);
    $customer->loadCount(['vehicles' => function (VehicleBuilder $q): void {
        $q->whereElectric();
    }]);
    $customers->loadSum(['vehicles' => function (VehicleBuilder $q): void {
        $q->whereElectric();
    }], 'year');
}

/** A declared type that is not the related builder is reported like a direct closure argument. */
function test_typed_incompatible_reported(Customer $customer): void
{
    Customer::query()->withCount(['vehicles' => function (Relation $q): void {
        $q->where('year', 2020);
    }]);
    $customer->loadCount(['vehicles' => function (WorkOrderBuilder $q): void {
        $q->whereCompleted();
    }]);
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 1 of takesInt expects int, but App\Builders\VehicleBuilder<App\Models\Vehicle> provided
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Eloquent\Builder::withCount expects array{vehicles?: Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, ...<array-key, mixed>}, but array{vehicles: Closure[write-props|read-globals|write-globals|write-refs|io|time](Illuminate\Database\Eloquent\Relations\Relation):void} provided
  offset 'vehicles' expects Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, Closure[write-props|read-globals|write-globals|write-refs|io|time](Illuminate\Database\Eloquent\Relations\Relation):void provided
InvalidArgument on line %d: Argument 1 of App\Models\Customer::loadCount expects array{vehicles?: Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, ...<array-key, array<array-key, mixed>|callable[impure](Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>):mixed|string>}, but array{vehicles: Closure[write-props|read-globals|write-globals|write-refs|io|time](App\Builders\WorkOrderBuilder):void} provided
  offset 'vehicles' expects Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, Closure[write-props|read-globals|write-globals|write-refs|io|time](App\Builders\WorkOrderBuilder):void provided
