<?php
// psalm-tester: requires laravel/framework >=13.41.0
declare(strict_types=1);

use App\Models\Mechanic;
use function Psalm\Testing\assertType;

/**
 * Laravel 13.41 changed the BelongsToMany docblocks from `object{pivot: TPivotModel}` to
 * `object{TAccessor: TPivotModel}`. Psalm reads `TAccessor` as a literal property name, so every method the
 * stubs do not re-declare lost `->pivot` (#2254). The or-create methods return the model with
 * an optional `pivot` (#2364).
 */
function belongs_to_many_methods_keep_pivot_shape(Mechanic $mechanic): void
{
    $relation = $mechanic->specializations();

    $_get = $relation->get();
    assertType('\Illuminate\Database\Eloquent\Collection<int, \App\Models\MechanicSpecialization&object{pivot:\Illuminate\Database\Eloquent\Relations\Pivot}>', $_get);

    $_pivot = $relation->get()->first()?->pivot;
    assertType('\Illuminate\Database\Eloquent\Relations\Pivot|null', $_pivot);

    $_sole = $relation->findSole(1);
    assertType('\App\Models\MechanicSpecialization&object{pivot:\Illuminate\Database\Eloquent\Relations\Pivot}', $_sole);

    $_restore_or_create = $relation->restoreOrCreate(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization&object{pivot?:\Illuminate\Database\Eloquent\Relations\Pivot}', $_restore_or_create);

    $_create_or_restore = $relation->createOrRestore(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization&object{pivot?:\Illuminate\Database\Eloquent\Relations\Pivot}', $_create_or_restore);

    $_increment_or_create = $relation->incrementOrCreate(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization&object{pivot?:\Illuminate\Database\Eloquent\Relations\Pivot}', $_increment_or_create);

    $_create_quietly = $relation->createQuietly(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization', $_create_quietly);

    $_create_many_quietly = $relation->createManyQuietly([['name' => 'x']]);
    assertType('list<\App\Models\MechanicSpecialization>', $_create_many_quietly);

    $_force_create = $relation->forceCreate(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization', $_force_create);

    $_force_create_quietly = $relation->forceCreateQuietly(['name' => 'x']);
    assertType('\App\Models\MechanicSpecialization', $_force_create_quietly);

    $_chunk_map = $relation->chunkMap(static function ($specialization): object {
        assertType('\App\Models\MechanicSpecialization&object{pivot:\Illuminate\Database\Eloquent\Relations\Pivot}', $specialization);
        return $specialization->pivot;
    });
    assertType('\Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Relations\Pivot>', $_chunk_map);
    // The value type is still open; assertType() resolves it first.
    $_w = [$_chunk_map];
    /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, `_0:Illuminate\Database\Eloquent\Relations\Pivot>}"
}
?>
