--FILE--
<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Collections\AggregateOverridingCollection;
use App\Models\AggregateCollectionModel;
use App\Models\AggregateOverridingModel;
use App\Models\CombiningModel;
use App\Models\Customer;
use App\Models\CustomRelationOwner;
use App\Models\DamageReport;
use App\Models\DocblockBuilderOwner;
use App\Models\ForwardingModel;
use App\Models\SelectOverridingModel;
use App\Models\Supplier;
use App\Models\UnknownCollectionModel;
use App\Models\WhereKeyOverridingModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/*
 * Aggregate constraint closures keep the stub's contract wherever the key or the receiver does not name exactly one
 * related builder: `$q` is mixed under `withCount()`/`withSum()`/... (`mixed`/`string|array` relations) and under
 * `Model::loadSum()`/... (`array|string`), and the bare `Builder<Model>` the `callable(Builder)` element of
 * `Model::loadCount()` and the Eloquent Collection stubs gives. Each case would change if its own decline gate were
 * removed.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1778
 */

function takes_mixed(mixed $_value): void {}

/** Laravel calls the relation by name (`$model->{$name}()`): a dot path or a `:columns` key is a runtime error. */
function test_dot_path_and_columns_keys_decline(): void
{
    Customer::query()->withCount(['vehicles.workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    Customer::query()->withCount(['vehicles:id' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    Customer::query()->withCount(['vehicles:id as electric_count' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/** A nested array flattens to dot paths, and a closure under a numeric key is never applied as a constraint. */
function test_nested_array_and_numeric_key_decline(): void
{
    Customer::query()->withCount(['vehicles' => ['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]]);
    Customer::query()->withCount([function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/** Only `relation as alias` (three space-separated segments) is an alias: anything else is the relation name. */
function test_malformed_alias_declines(): void
{
    Customer::query()->withCount(['vehicles  as electric_count' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    Customer::query()->withCount(['vehicles as' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/** An unknown relation and a MorphTo (no single related model) name no builder. */
function test_unresolvable_relations_decline(): void
{
    Customer::query()->withCount(['missingRelation' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    DamageReport::query()->withCount(['reportable' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/**
 * A spread or computed key anywhere in the literal declines the whole call.
 *
 * @param array<string, string> $extra
 */
function test_partially_dynamic_literal(array $extra, string $key): void
{
    Customer::query()->withCount([$key => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    Customer::query()->withCount([...$extra, 'vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    Customer::query()->withSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }, $key => 'unused'], 'year');
}

/** Unpacked arguments cannot be mapped to parameters, and a closure held in a variable is not a literal entry. */
function test_unpacked_and_variable_closures_decline(): void
{
    Customer::query()->withCount(...[['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]]);
    $constraint = function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    };
    Customer::query()->withCount(['vehicles' => $constraint]);
}

/**
 * Union, template and unknown-model receivers name no single model.
 *
 * @template TModel of Model
 * @param Builder<TModel> $template
 */
function test_unknown_receivers_decline(bool $flag, Customer|Supplier $either, Builder $template): void
{
    $builder = $flag ? Customer::query() : Supplier::query();
    $builder->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    $either->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
    $template->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/**
 * A builder overriding the called method keeps its own contract.
 *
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
 * A builder overriding `withAggregate()`, which every aggregate method delegates to.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class AggregateOverridingBuilder extends Builder
{
    /** @inheritDoc */
    #[\Override]
    public function withAggregate($relations, $column, $function = null)
    {
        parent::withAggregate($relations, $column, $function);

        return $this;
    }
}

/**
 * @param CountOverridingBuilder<Customer> $counting
 * @param AggregateOverridingBuilder<Customer> $aggregating
 */
function test_builder_overrides_decline(CountOverridingBuilder $counting, AggregateOverridingBuilder $aggregating): void
{
    $counting->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    $aggregating->withSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }], 'year');
}

/**
 * A collection overriding `loadAggregate()`, which every collection aggregate delegates to.
 *
 * @param AggregateOverridingCollection<int, Customer> $customers
 */
function test_collection_override_declines(AggregateOverridingCollection $customers): void
{
    $customers->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
}

/**
 * Owner classes whose own code the constraint passes through: a builder overriding `combineConstraints()`, a model
 * overriding `__callStatic()`, a model whose collection is unknown, and a Relation receiver that is not Laravel's.
 */
function test_owner_overrides_decline(CombiningModel $combining, UnknownCollectionModel $unknown, CustomRelationOwner $owner): void
{
    CombiningModel::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    $combining->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
    ForwardingModel::withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    $unknown->loadSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }], 'year');
    $owner->vehicles()->withCount(['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/**
 * A model's `load*()` aggregates run `newCollection([$this])->loadAggregate()`: a model overriding `loadAggregate()`,
 * or one whose registered collection overrides it, keeps its own contract.
 */
function test_model_host_load_aggregate_overrides_decline(AggregateOverridingModel $overriding, AggregateCollectionModel $collected): void
{
    $overriding->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
    $collected->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
}

/**
 * The owner model's query `Collection::loadAggregate()` builds runs `whereKey()` and `select()` before
 * `withAggregate()`: a builder overriding `whereKey()`, or declaring its own `select()` (which may return another
 * builder), keeps its own contract.
 */
function test_owner_query_overrides_decline(WhereKeyOverridingModel $whereKey, SelectOverridingModel $select): void
{
    $whereKey->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
    $select->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
}

/**
 * A variadic param is not typed (like the plain `whereHas()` slot), and a repeated literal key keeps only its last
 * value at runtime, so the closure under its first occurrence is never applied.
 */
function test_variadic_param_and_repeated_literal_key_decline(): void
{
    Customer::query()->withCount(['vehicles' => function (...$q): void {
        /** @psalm-check-type-exact $q = array<array-key, mixed> */
        takes_mixed($q);
    }]);
    /** @psalm-suppress DuplicateArrayKey */
    Customer::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }, 'vehicles' => 'trim']);
}

/**
 * A key naming a userland relation class: it may override `getRelationExistenceQuery()`, or reorder its templates
 * (`SwappedHasMany` binds its first one to the declaring model), so its related builder is not proven.
 */
function test_custom_relation_class_keys_decline(): void
{
    CustomRelationOwner::query()->withCount(['swapped' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    CustomRelationOwner::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/** A related model whose builder the plugin cannot see (a docblock-only `newEloquentBuilder()`). */
function test_unknown_related_builder_declines(DocblockBuilderOwner $owner): void
{
    DocblockBuilderOwner::query()->withCount(['children' => function ($q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
    $owner->loadCount(['children' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Model> */
        takes_mixed($q);
    }]);
}

/** A by-reference param is valid for Laravel (`combineConstraints()` passes a local variable): never report a mismatch. */
function test_by_reference_param_declines(): void
{
    Customer::query()->withCount(['vehicles' => function (VehicleBuilder &$q): void {
        takes_mixed($q);
    }]);
    Customer::query()->withCount(['vehicles' => function (&$q): void {
        /** @psalm-check-type-exact $q = mixed */
        takes_mixed($q);
    }]);
}

/**
 * A loop widens the receiver to a union on a later pass: the related builder inferred on the first pass is revoked, so
 * the untyped closure is not left with `VehicleBuilder` (which would make the check below redundant).
 */
function test_loop_widening_revokes_earlier_inference(bool $flag, bool $other): void
{
    $builder = Customer::query();

    while ($flag) {
        $builder->withCount(['vehicles' => function ($q): void {
            if ($q instanceof VehicleBuilder) {
                takes_mixed($q);
            }
        }]);

        $builder = $other ? Customer::query() : Supplier::query();
    }
}
?>
--EXPECTF--
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
MissingClosureParamType on line %d: Parameter $q has no provided type
