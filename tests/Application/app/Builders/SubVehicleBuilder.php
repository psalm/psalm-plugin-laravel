<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Model;

/**
 * Second generic level: the model reaches `Builder` through `VehicleBuilder`'s own template.
 *
 * @template T of Model
 * @extends VehicleBuilder<T>
 */
final class SubVehicleBuilder extends VehicleBuilder {}
