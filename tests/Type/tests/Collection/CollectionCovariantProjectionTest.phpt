--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\CollectionCovariantProjection;

use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Both collection classes are invariant, and Laravel 13.36+ types `belongsToMany()->get()` items with their
 * pivot. A `covariant` type argument accepts such a result as a collection of the plain model (#1860).
 *
 * @param Collection<int, covariant MechanicSpecialization> $specializations
 */
function takes_support(Collection $specializations): ?MechanicSpecialization
{
    return $specializations->first();
}

/** @param EloquentCollection<int, covariant MechanicSpecialization> $specializations */
function takes_eloquent(EloquentCollection $specializations): ?MechanicSpecialization
{
    return $specializations->filter(static fn (MechanicSpecialization $s): bool => $s->exists)->first();
}

/** @return Collection<int, covariant MechanicSpecialization> */
function returns_support(Mechanic $mechanic): Collection
{
    return $mechanic->specializations()->get();
}

/** @return EloquentCollection<int, covariant MechanicSpecialization> */
function returns_eloquent(Mechanic $mechanic): EloquentCollection
{
    return $mechanic->specializations()->get();
}

function passes(Mechanic $mechanic): void
{
    takes_support($mechanic->specializations()->get());
    takes_eloquent($mechanic->specializations()->get());
}

/** @param EloquentCollection<int, covariant MechanicSpecialization> $projected */
function model_arguments(EloquentCollection $projected, MechanicSpecialization $specialization): void
{
    $_ = $projected->contains($specialization);
    $_ = $projected->doesntContain($specialization);
    $_ = $projected->diff([$specialization]);
    $_ = $projected->intersect([$specialization]);
}

/** @param EloquentCollection<int, MechanicSpecialization> $_specializations */
function takes_plain(EloquentCollection $_specializations): void {}

/**
 * @param EloquentCollection<int, Vehicle> $vehicles
 * @param EloquentCollection<int, covariant MechanicSpecialization> $projected
 */
function still_rejected(EloquentCollection $vehicles, EloquentCollection $projected, MechanicSpecialization $specialization): void
{
    takes_support($vehicles);
    takes_eloquent($vehicles);
    takes_plain($projected);
    $projected[] = $specialization;
}
--EXPECTF--
InvalidArgument on line %d: Argument 1 of App\Sandbox\CollectionCovariantProjection\takes_support expects Illuminate\Support\Collection<int, covariant App\Models\MechanicSpecialization>, but Illuminate\Database\Eloquent\Collection<int, App\Models\Vehicle> provided
InvalidArgument on line %d: Argument 1 of App\Sandbox\CollectionCovariantProjection\takes_eloquent expects Illuminate\Database\Eloquent\Collection<int, covariant App\Models\MechanicSpecialization>, but Illuminate\Database\Eloquent\Collection<int, App\Models\Vehicle> provided
ArgumentTypeCoercion on line %d: Argument 1 of App\Sandbox\CollectionCovariantProjection\takes_plain expects Illuminate\Database\Eloquent\Collection<int, App\Models\MechanicSpecialization>, but parent type Illuminate\Database\Eloquent\Collection<int, covariant App\Models\MechanicSpecialization> provided
InvalidArgument on line %d: Argument 2 of Illuminate\Database\Eloquent\Collection::offsetSet expects never, but App\Models\MechanicSpecialization provided
