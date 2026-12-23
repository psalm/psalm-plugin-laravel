<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * KNOWN LIMITATION: after `->as('membership')` Laravel hydrates the pivot under `membership` only; `->pivot` does
 * not exist at runtime. Laravel's own docblocks express this as `object{TAccessor: TPivotModel}`, but Psalm reads the
 * key of an object shape literally and cannot substitute the template (vimeo/psalm#14196), so the stubs keep the
 * `pivot` key and an aliased relation's result still exposes `->pivot` here. Reading `->pivot` on the aliased result
 * is therefore accepted although it is `null` at runtime.
 *
 * See the "Pivot shape rule" caveat in stubs/common/Database/Eloquent/Relations/BelongsToMany.phpstub.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function aliased_accessor_still_exposes_pivot(BelongsToMany $relation): void
{
    $_pivot = $relation->as('membership')->sole()->pivot;
                                                                 \Psalm\Testing\assertType('SpecializationPivot', $_pivot);
}
?>
