--FILE--
<?php declare(strict_types=1);

use App\Contracts\HasTitle;
use App\Models\Customer;
use App\Models\Part;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A fluent builder call on a `Model` or a `T of Model` returns the builder.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2695
 */

/** @param class-string<Model> $class */
function base_model(Model $model, ?Model $nullable, string $class): int
{
    $_eloquent = $model->where('id', 1);
    /** @psalm-check-type-exact $_eloquent = Builder<Model> */
    $_nullsafe = $nullable?->select('id');
    /** @psalm-check-type-exact $_nullsafe = Builder<Model>|null */
    $_static = $class::orderBy('id');
    /** @psalm-check-type-exact $_static = Builder<Model> */

    $model->whereIn('id', [1])->with(['parts' => function ($query) {
        /** @psalm-check-type-exact $query = \Illuminate\Database\Eloquent\Relations\Relation */
        return $query;
    }]);

    return $model->whereIn('id', [1])->update(['active' => false]);
}

/** @template T of Model */
abstract class Repository
{
    /** @param T $model */
    public function __construct(protected Model $model) {}

    /** @return Builder<T> */
    public function active(): Builder
    {
        return $this->model->where('active', true);
    }

    /** @return T|null */
    public function firstOf(int ...$ids): ?Model
    {
        return $this->model->whereIn('id', $ids)->first();
    }
}

/**
 * @template T of Model
 * @param T&HasTitle $model
 * @return Builder<T&HasTitle>
 */
function template_intersection(Model $model): Builder
{
    return $model->whereIn('id', [1]);
}

/**
 * The other members of a union receiver keep their own type.
 *
 * @param Model|Builder<Customer> $builder
 * @param Model|HasMany<Part, Customer> $relation
 */
function unions(Model|Builder $builder, Model|HasMany $relation, Model|QueryBuilder $query): void
{
    $_builder = $builder->orderBy('id');
    /** @psalm-check-type-exact $_builder = Builder<Customer>|Builder<Model> */
    $_relation = $relation->where('id', 1);
    /** @psalm-check-type-exact $_relation = Builder<Model>|HasMany<Part, Customer> */
    $_query = $query->orderBy('id');
    /** @psalm-check-type-exact $_query = Builder<Model>|QueryBuilder */
}

/** Declined: a method that is not fluent, and one that the model declares itself. */
function declined(Model $model): void
{
    $_count = $model->count();
    /** @psalm-check-type-exact $_count = int<0, max> */
    $_loaded = $model->load('parts');
    /** @psalm-check-type-exact $_loaded = Model */
}
?>
--EXPECTF--
