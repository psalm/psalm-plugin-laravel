<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * `sole()` runs the relation's own `get()`, which hydrates the pivot like `first()` does (#2362).
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_sole_hydrates_the_pivot(BelongsToMany $relation): void
{
    $_ = $relation->sole();
                                                                                                  \Psalm\Testing\assertType('MechanicSpecialization&object{pivot: SpecializationPivot}', $_);
}
?>
