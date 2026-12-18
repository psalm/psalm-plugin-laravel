--FILE--
<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Only methods that run the relation's own `get()` hydrate the pivot relation on the returned model (#2364).
 * `create()`/`save()` attach a model but never set the pivot relation on it, and `firstOrNew()` / `firstOrCreate()` /
 * `updateOrCreate()` / `createOrFirst()` / `findOrNew()` reach a pivot-less model on at least one branch, so those
 * return the plain related model.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_create_family_does_not_promise_a_pivot(BelongsToMany $relation, MechanicSpecialization $model): void
{
    $_create = $relation->create(['name' => 'x']);
    /** @psalm-check-type-exact $_create = MechanicSpecialization */

    $_save = $relation->save($model);
    /** @psalm-check-type-exact $_save = MechanicSpecialization */

    $_save_quietly = $relation->saveQuietly($model);
    /** @psalm-check-type-exact $_save_quietly = MechanicSpecialization */

    $_create_many = $relation->createMany([['name' => 'x']]);
    /** @psalm-check-type-exact $_create_many = list<MechanicSpecialization> */

    $_create_or_first = $relation->createOrFirst(['name' => 'x']);
    /** @psalm-check-type-exact $_create_or_first = MechanicSpecialization */

    $_first_or_create = $relation->firstOrCreate(['name' => 'x']);
    /** @psalm-check-type-exact $_first_or_create = MechanicSpecialization */

    $_update_or_create = $relation->updateOrCreate(['name' => 'x']);
    /** @psalm-check-type-exact $_update_or_create = MechanicSpecialization */

    $_first_or_new = $relation->firstOrNew(['name' => 'x']);
    /** @psalm-check-type-exact $_first_or_new = MechanicSpecialization */

    $_find_or_new = $relation->findOrNew(1);
    /** @psalm-check-type-exact $_find_or_new = MechanicSpecialization */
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
