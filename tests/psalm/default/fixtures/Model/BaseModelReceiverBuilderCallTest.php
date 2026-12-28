<?php declare(strict_types=1);

use App\Contracts\HasTitle;
use App\Models\Customer;
use App\Models\Part;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use function Psalm\Testing\assertType;

/**
 * A fluent builder call on a `Model` or a `T of Model` returns the builder.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2695
 */

/** @param class-string<Model> $class */
function base_model(Model $model, ?Model $nullable, string $class): int
{
    $_eloquent = $model->where('id', 1);
    assertType('Builder<Model>', $_eloquent);
    $_nullsafe = $nullable?->select('id');
    assertType('Builder<Model>|null', $_nullsafe);
    $_static = $class::orderBy('id');
    assertType('Builder<Model>', $_static);

    $model->whereIn('id', [1])->with(['parts' => function ($query) {
        assertType('\Illuminate\Database\Eloquent\Relations\Relation<Model, Model, mixed>', $query);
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
    assertType('Builder<Customer>|Builder<Model>', $_builder);
    $_relation = $relation->where('id', 1);
    assertType('Builder<Model>|HasMany<Part, Customer>', $_relation);
    $_query = $query->orderBy('id');
    assertType('Builder<Model>|QueryBuilder', $_query);
}

/** Declined: a method that is not fluent, and one that the model declares itself. */
function declined(Model $model): void
{
    $_count = $model->count();
    assertType('int<0, max>', $_count);
    $_loaded = $model->load('parts');
    assertType('Model', $_loaded);
}
?>
