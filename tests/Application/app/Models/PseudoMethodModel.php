<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\PseudoMethodContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Declares `@method` names, own and through an interface, that relations are also registered under, and registers
 * relations from closures written in its own scope.
 *
 * @method string instancePseudo()
 * @method static string staticPseudo()
 */
final class PseudoMethodModel extends Model implements PseudoMethodContract
{
    public static function registerResolvers(): void
    {
        self::resolveRelationUsing('selfParamVehicles', static fn(self $model) => $model->hasMany(Vehicle::class));
        self::resolveRelationUsing('staticRelated', static fn(self $model) => $model->hasMany(static::class));
    }

    /** @return HasMany<Vehicle, Customer> */
    public static function customerVehicles(Customer $customer): HasMany
    {
        return $customer->hasMany(Vehicle::class);
    }
}
