<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

// Laravel bounds saveMany()'s container by Collection<array-key, TRelatedModel>. Collection's
// TKey is invariant, so an int-keyed Eloquent collection used to fail that bound with
// ArgumentTypeCoercion and lose its type on the return.

/**
 * @param EloquentCollection<int, MechanicSpecialization> $specializations
 * @return EloquentCollection<int, MechanicSpecialization>
 */
function save_eloquent_collection(Mechanic $mechanic, EloquentCollection $specializations): EloquentCollection
{
                                                                                           
    $saved = $mechanic->specializations()->saveMany($specializations); \Psalm\Testing\assertType('EloquentCollection<int, MechanicSpecialization>', $saved);

    return $saved;
}

/**
 * @param Collection<string, MechanicSpecialization> $specializations
 * @return Collection<string, MechanicSpecialization>
 */
function save_quietly_string_keyed(Mechanic $mechanic, Collection $specializations): Collection
{
                                                                                      
    $saved = $mechanic->specializations()->saveManyQuietly($specializations); \Psalm\Testing\assertType('Collection<string, MechanicSpecialization>', $saved);

    return $saved;
}

/** @return list{MechanicSpecialization} */
function save_array(Mechanic $mechanic): array
{
                                                                        
    $saved = $mechanic->specializations()->saveMany([new MechanicSpecialization()]); \Psalm\Testing\assertType('list{MechanicSpecialization}', $saved);

    return $saved;
}
?>
