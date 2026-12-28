--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\DocblockBuilderChild;
use App\Models\InheritedBuilderModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The closure of `where()` / `orWhere()` keeps the type of the stub when the call is not a nested where, or when the
 * builder that Laravel passes is not a known custom builder.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1677
 */

/** `orWhere()` with two arguments always compares, also with null. */
function test_subquery_form(): void
{
    Vehicle::query()->orWhere(function (QueryBuilder $q): void {
        $q->select('type');
    }, 'Pro');
    Vehicle::query()->orWhere(function (QueryBuilder $q): void {
        $q->select('type');
    }, null);
    Vehicle::query()->where(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Vehicle> */
        $q->select('type');
    }, 'Pro');
}

function test_non_literal_operator(?string $operator): void
{
    Vehicle::query()->where(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Vehicle> */
        $q->select('type');
    }, $operator, 'Pro');
    Vehicle::query()->orWhere(function (QueryBuilder $q): void {
        $q->select('type');
    }, $operator, 'Pro');
}

/** @param list<string> $rest */
function test_unpacked_arguments(array $rest): void
{
    Vehicle::query()->orWhere(function (QueryBuilder $q): void {
        $q->select('type');
    }, ...$rest);
}

function test_model_without_custom_builder(): void
{
    Customer::query()->where(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->where('id', 1);
    });
}

/** The plugin does not register a builder that only a docblock names. */
function test_unknown_builder(): void
{
    DocblockBuilderChild::query()->where(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<DocblockBuilderChild> */
        $q->where('id', 1);
    });
}

/** A `Builder<static>` receiver, also the usual scope docblock, keeps `static` in the closure. */
function test_static_model(): void
{
    InheritedBuilderModel::whereNot(function ($q): void {
        $q->where(function ($nested): void {
            /** @psalm-check-type-exact $nested = Builder<InheritedBuilderModel&static> */
            $nested->where('id', 1);
        });
    });
}

/**
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class WhereOverridingBuilder extends Builder
{
    /**
     * @param (\Closure(self<TModel>, string): mixed)|string|array<array-key, mixed>|\Illuminate\Contracts\Database\Query\Expression $column
     * @return $this
     */
    #[\Override]
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        return $this;
    }
}

/**
 * `orWhere()` runs through the overridden `where()`.
 *
 * @param WhereOverridingBuilder<Vehicle> $builder
 */
function test_userland_override(WhereOverridingBuilder $builder): void
{
    $builder->where(function ($q, $label): void {
        /** @psalm-check-type-exact $q = WhereOverridingBuilder<Vehicle> */
        $q->select($label);
    });
    $builder->orWhere(function (WhereOverridingBuilder $q, string $label): void {
        $q->select($label);
    });
}

/** @param Builder<Vehicle>|Builder<Customer> $builder */
function test_union_receiver(Builder $builder): void
{
    $builder->orWhere(function (Builder $q): void {
        $q->where('id', 1);
    });
}
?>
--EXPECTF--
MissingParamType on line %d: Parameter $operator has no provided type
MissingParamType on line %d: Parameter $value has no provided type
MissingParamType on line %d: Parameter $boolean has no provided type
