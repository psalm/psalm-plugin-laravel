<?php
// psalm-tester: requires laravel/framework >=13.41.0
declare(strict_types=1);

use App\Models\Mechanic;

/**
 * Laravel 13.41 changed the BelongsToMany docblocks from `object{pivot: TPivotModel}` to
 * `object{TAccessor: TPivotModel}`. Psalm reads `TAccessor` as a literal property name, so every method the
 * stubs do not re-declare lost `->pivot` (#2254). Traces, not check-type: Psalm compares object shapes inside
 * an intersection by name only, so check-type cannot pin the keys. The or-create methods return the model with
 * an optional `pivot` (#2364).
 */
function belongs_to_many_methods_keep_pivot_shape(Mechanic $mechanic): void
{
    $relation = $mechanic->specializations();

    $_get = $relation->get();
    /** @psalm-trace $_get */

    $_pivot = $relation->get()->first()?->pivot; // error: Trace "$_get: Illuminate\Database\Eloquent\Collection<int, App\Models\MechanicSpecialization&object{pivot:Illuminate\Database\Eloquent\Relations\Pivot}>"
    /** @psalm-trace $_pivot */

    $_sole = $relation->findSole(1); // error: Trace "$_pivot: Illuminate\Database\Eloquent\Relations\Pivot|null"
    /** @psalm-trace $_sole */

    $_restore_or_create = $relation->restoreOrCreate(['name' => 'x']); // error: Trace "$_sole: App\Models\MechanicSpecialization&object{pivot:Illuminate\Database\Eloquent\Relations\Pivot}"
    /** @psalm-trace $_restore_or_create */

    $_create_or_restore = $relation->createOrRestore(['name' => 'x']); // error: Trace "$_restore_or_create: App\Models\MechanicSpecialization&object{pivot?:Illuminate\Database\Eloquent\Relations\Pivot}"
    /** @psalm-trace $_create_or_restore */

    $_increment_or_create = $relation->incrementOrCreate(['name' => 'x']); // error: Trace "$_create_or_restore: App\Models\MechanicSpecialization&object{pivot?:Illuminate\Database\Eloquent\Relations\Pivot}"
    /** @psalm-trace $_increment_or_create */

    $_create_quietly = $relation->createQuietly(['name' => 'x']); // error: Trace "$_increment_or_create: App\Models\MechanicSpecialization&object{pivot?:Illuminate\Database\Eloquent\Relations\Pivot}"
    /** @psalm-trace $_create_quietly */

    $_create_many_quietly = $relation->createManyQuietly([['name' => 'x']]); // error: Trace "$_create_quietly: App\Models\MechanicSpecialization"
    /** @psalm-trace $_create_many_quietly */

    $_force_create = $relation->forceCreate(['name' => 'x']); // error: Trace "$_create_many_quietly: list<App\Models\MechanicSpecialization>"
    /** @psalm-trace $_force_create */

    $_force_create_quietly = $relation->forceCreateQuietly(['name' => 'x']); // error: Trace "$_force_create: App\Models\MechanicSpecialization"
    /** @psalm-trace $_force_create_quietly */

    $_chunk_map = $relation->chunkMap(static function ($specialization): object { // error: Trace "$_force_create_quietly: App\Models\MechanicSpecialization"
        /** @psalm-trace $specialization */
        return $specialization->pivot; // error: Trace "$specialization: App\Models\MechanicSpecialization&object{pivot:Illuminate\Database\Eloquent\Relations\Pivot}"
    });
    /** @psalm-trace $_chunk_map */ // error: Trace "$_chunk_map: Illuminate\Support\Collection<int, `_0:Illuminate\Database\Eloquent\Relations\Pivot>"
}
?>
