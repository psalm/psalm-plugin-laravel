<?php declare(strict_types=1);

namespace App\Sandbox\EloquentCollectionAcceptsAnyModel;

use App\Models\Customer;
use App\Models\MechanicSpecialization;
use App\Models\Vehicle;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The argument is only compared, never stored, so it need not be a `TModel` (#2363). The pivot shape is what
 * `belongsToMany()->get()` returns on Laravel 13.36+, declared here to hold on every version.
 *
 * @param EloquentCollection<int, MechanicSpecialization&object{pivot: Pivot}> $pivots
 * @param EloquentCollection<int, MechanicSpecialization> $plain
 * @param EloquentCollection<int, MechanicSpecialization>|EloquentCollection<int, Vehicle> $either
 */
function lookups(
    EloquentCollection $pivots,
    EloquentCollection $plain,
    EloquentCollection $either,
    MechanicSpecialization $specialization,
    Vehicle $vehicle,
): void {
    $_ = $pivots->contains($specialization);
    $_ = $pivots->doesntContain($specialization);
    $_ = $pivots->contains($vehicle);
    $_ = $either->contains($vehicle);
    $_ = $pivots->contains($specialization->getKey());
    $_ = $pivots->contains('name', '=', 'engine');
    $_ = $pivots->contains(static fn (MechanicSpecialization $s, int $key): bool => $key > 0 && $s->is($specialization));

    $_diff = $pivots->diff($plain);
                                                                                                                

    $_diffArray = $pivots->diff([$specialization]); \Psalm\Testing\assertType('EloquentCollection<int, MechanicSpecialization&object{pivot: Pivot}>', $_diff);
                                                                                                                     

    $_intersect = $pivots->intersect([$specialization]); \Psalm\Testing\assertType('EloquentCollection<int, MechanicSpecialization&object{pivot: Pivot}>', $_diffArray);
                                                                                                                      \Psalm\Testing\assertType('EloquentCollection<int, MechanicSpecialization&object{pivot: Pivot}>', $_intersect);
}

/**
 * An auth user is often typed as the contract, not as the user model.
 *
 * @param EloquentCollection<int, Customer> $customers
 */
function auth_user(EloquentCollection $customers, Authenticatable $user): void
{
    $_ = $customers->contains($user);
    $_ = $customers->doesntContain($user);
}

/**
 * `concat()` combines a pivot result with plain models.
 *
 * @param EloquentCollection<int, MechanicSpecialization&object{pivot: Pivot}> $pivots
 *
 * @return EloquentCollection<int, MechanicSpecialization>
 */
function concat_combines(EloquentCollection $pivots, MechanicSpecialization $specialization): EloquentCollection
{
    return $pivots->concat([$specialization]);
}

/**
 * `merge()` stores the argument and replaces items with the same key, so another model stays reported.
 *
 * @param EloquentCollection<int, MechanicSpecialization> $plain
 * @param EloquentCollection<int, Vehicle> $vehicles
 */
function merge_rejects_another_model(EloquentCollection $plain, EloquentCollection $vehicles): void
{
    $_ = $plain->merge($vehicles); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::merge expects iterable<array-key, App\Models\MechanicSpecialization>, but Illuminate\Database\Eloquent\Collection<int, App\Models\Vehicle> provided"
}

/** @param EloquentCollection<int, MechanicSpecialization> $plain */
function non_models_are_rejected(EloquentCollection $plain): void
{
    $_ = $plain->contains(new \stdClass()); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::contains expects Illuminate\Contracts\Auth\Authenticatable|Illuminate\Database\Eloquent\Model|array-key|callable[impure](App\Models\MechanicSpecialization, int):bool, but stdClass provided"
    $_ = $plain->doesntContain(new \stdClass()); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::doesntContain expects Illuminate\Contracts\Auth\Authenticatable|Illuminate\Database\Eloquent\Model|array-key|callable[impure](App\Models\MechanicSpecialization, int):bool, but stdClass provided"
    $_ = $plain->contains(static fn (Vehicle $v): bool => $v->exists); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::contains expects Illuminate\Contracts\Auth\Authenticatable|Illuminate\Database\Eloquent\Model|array-key|callable[impure](App\Models\MechanicSpecialization, int):bool, but Closure[read-props](App\Models\Vehicle):bool provided"
    $_ = $plain->diff([1, 2]); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::diff expects iterable<array-key, Illuminate\Database\Eloquent\Model>, but list{1, 2} provided"
    $_ = $plain->intersect(['x']); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::intersect expects iterable<array-key, Illuminate\Database\Eloquent\Model>, but list{'x'} provided"
}
