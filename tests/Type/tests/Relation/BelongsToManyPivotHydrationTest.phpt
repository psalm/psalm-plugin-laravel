--FILE--
<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Only methods that run the relation's own `get()` hydrate the pivot relation on the returned model (#2364).
 * `create()` and its siblings only `attach()` the new model, and `firstOrNew()` reads through the related model's
 * own query, so none of them ever carries a pivot: they return the plain related model.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_never_hydrating_methods_return_the_plain_model(BelongsToMany $relation): void
{
    $_create = $relation->create(['name' => 'x']);
    /** @psalm-check-type-exact $_create = MechanicSpecialization */

    $_create_many = $relation->createMany([['name' => 'x']]);
    /** @psalm-check-type-exact $_create_many = list<MechanicSpecialization> */

    $_first_or_new = $relation->firstOrNew(['name' => 'x']);
    /** @psalm-check-type-exact $_first_or_new = MechanicSpecialization */
}

/**
 * `save()` and `saveQuietly()` return the instance passed in, so the result keeps whatever shape the caller had:
 * a pivot the model already carried survives, and none is added to a model that had none.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 * @param MechanicSpecialization&object{pivot: SpecializationPivot} $fetched
 */
function test_save_preserves_the_shape_of_its_argument(BelongsToMany $relation, MechanicSpecialization $model, $fetched): void
{
    $_plain = $relation->save(new MechanicSpecialization());
    /** @psalm-check-type-exact $_plain = MechanicSpecialization */

    $_plain_quietly = $relation->saveQuietly($model);
    /** @psalm-check-type-exact $_plain_quietly = MechanicSpecialization */

    $_shaped = $relation->save($fetched);
    /** @psalm-check-type-exact $_shaped = MechanicSpecialization&object{pivot: SpecializationPivot} */

    $_shaped_quietly = $relation->saveQuietly($fetched);
    /** @psalm-check-type-exact $_shaped_quietly = MechanicSpecialization&object{pivot: SpecializationPivot} */

    echo $_shaped->pivot->exists;
}

/**
 * `firstOrCreate()`, `createOrFirst()`, `updateOrCreate()` and the single-id `findOrNew()` return a pivot-carrying
 * model only when the row was already attached to the parent, so `pivot` is optional on them. An unguarded read is
 * reported; `?->`, `isset()` and `!== null` are clean.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_conditional_methods_make_the_pivot_optional(BelongsToMany $relation): void
{
    $first_or_create = $relation->firstOrCreate(['name' => 'x']);
    echo $first_or_create->pivot->exists;

    $create_or_first = $relation->createOrFirst(['name' => 'x']);
    echo $create_or_first->pivot->exists;

    $update_or_create = $relation->updateOrCreate(['name' => 'x']);
    echo $update_or_create->pivot->exists;

    $find_or_new = $relation->findOrNew(1);
    echo $find_or_new->pivot->exists;
}

/**
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_conditional_methods_accept_guarded_pivot_reads(BelongsToMany $relation): void
{
    echo $relation->firstOrCreate(['name' => 'x'])->pivot?->exists;

    $created = $relation->createOrFirst(['name' => 'x']);
    if (isset($created->pivot)) {
        echo $created->pivot->exists;
    }

    $updated = $relation->updateOrCreate(['name' => 'x']);
    if ($updated->pivot !== null) {
        echo $updated->pivot->exists;
    }

    $found = $relation->findOrNew(1);
    if (isset($found->pivot)) {
        echo $found->pivot->exists;
    }
}

/**
 * `findOrNew()` with several ids reads existing rows through `findMany()`, so that branch keeps the pivot.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_find_or_new_collection_branch_keeps_the_pivot(BelongsToMany $relation): void
{
    $_ = $relation->findOrNew([1, 2]);
    /** @psalm-check-type-exact $_ = \Illuminate\Database\Eloquent\Collection<int, MechanicSpecialization&object{pivot: SpecializationPivot}> */
}
?>
--EXPECTF--
PossiblyNullPropertyFetch on line %d: Cannot get property on possibly null variable $first_or_create->pivot of type App\Models\SpecializationPivot|null
PossiblyNullPropertyFetch on line %d: Cannot get property on possibly null variable $create_or_first->pivot of type App\Models\SpecializationPivot|null
PossiblyNullPropertyFetch on line %d: Cannot get property on possibly null variable $update_or_create->pivot of type App\Models\SpecializationPivot|null
PossiblyNullPropertyFetch on line %d: Cannot get property on possibly null variable $find_or_new->pivot of type App\Models\SpecializationPivot|null
