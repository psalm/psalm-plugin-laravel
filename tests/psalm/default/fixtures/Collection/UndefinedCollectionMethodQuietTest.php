<?php // calls on a collection that are not, or not provably, a query, relation or model method

declare(strict_types=1);

namespace App\Sandbox\UndefinedCollectionMethodQuiet;

use App\Models\Customer;
use App\Models\Shop;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** @param Collection<int, Customer> $customers */
function known_methods(Collection $customers, string $name): void
{
    echo $customers->count();
    $customers->each->delete();
    $customers->{$name}();
    // `Eloquent\Collection` has it, and the parameter accepts one
    $customers->load('vehicles');
}

/**
 * Registered in `tests/Type/macro-fixtures.php`.
 *
 * @param Collection<int, Customer> $customers
 * @param EloquentCollection<int, Customer> $models
 */
function macros(Collection $customers, EloquentCollection $models): void
{
    $customers->simplePaginate(5);
    $customers->cursorPaginate(5);
    $customers->reorder(5);
    $models->simplePaginate(5);
    $models->cursorPaginate(5);
    $models->reorder(5);
}

/**
 * The type is often a wrong docblock, or a model with `@mixin Collection`.
 *
 * @param Collection<int, mixed> $mixed
 */
function unknown_elements(Collection $bare, Collection $mixed, EloquentCollection $models): void
{
    $bare->delete();
    $mixed->delete();
    // Psalm fills in the template bound, `Model`
    $models->delete();
    // methods of both the collection and the builder keep the unknown elements one level deeper
    $bare->select(['id'])->orderBy('id');
    $bare->groupBy('x')->orderBy('id');
}

final class RelationTypedAsCollection extends Model
{
    /** @return EloquentCollection */ // error: InvalidReturnType
    public function shops()
    {
        return $this->belongsToMany(Shop::class); // error: InvalidReturnStatement
    }
}

/** Twice: the memoized type of the second call is no longer marked as one from a docblock. */
function relation_typed_as_collection(RelationTypedAsCollection $model): void
{
    $model->shops()->attach(1);
    $model->shops()->attach(2);
    $model->shops()->select(['id'])->orderBy('id');
}

/** An id of an unknown type gives a model or a collection. */
function model_or_collection(mixed $id): void
{
    Customer::query()->findOrFail($id)->delete();
}

/** @param Collection<int, Customer> $customers */
function guarded(Collection $customers): void
{
    if (\method_exists($customers, 'delete')) {
        $customers->delete();
    }

    if (\method_exists(Collection::class, 'delete')) {
        $customers->delete();
    }
}

/** @extends EloquentCollection<int, Vehicle> */
final class Fleet extends EloquentCollection
{
    public function truncate(): void {}
}

/**
 * @method void forceDelete()
 * @extends Collection<int, Vehicle>
 */
final class Tagged extends Collection {}

/**
 * The base type may hold a subclass that has the method.
 *
 * @param EloquentCollection<int, Vehicle> $vehicles
 * @param Collection<int, Vehicle> $tags
 */
function subclasses(Fleet $fleet, Tagged $tagged, EloquentCollection $vehicles, Collection $tags): void
{
    $fleet->truncate();
    $tagged->forceDelete();
    $vehicles->truncate();
    $tags->forceDelete();
}

/** @psalm-suppress UndefinedMagicMethod A suppression works as for Psalm's own report. */
function suppressed(): void
{
    Customer::all()->delete();
}

/** Not covered on purpose: a name Laravel does not know may be a macro or a method of a package's collection. */
function unknown_to_laravel(): void
{
    Customer::all()->archive();
}
