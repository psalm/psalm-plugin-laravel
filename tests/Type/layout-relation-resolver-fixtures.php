<?php

declare(strict_types=1);

/**
 * Closure layouts the code style would rewrite, so this file is excluded from php-cs-fixer and Rector. Required by
 * relation-resolver-fixtures.php.
 *
 * aureuserp's layout: the call's `)` on the line after the arrow function's body. PHP reports the arrow function's
 * end line as that `)` line, php-parser as the line of its last token.
 */

use App\Models\Vehicle;
use App\Models\WorkOrder;

Vehicle::resolveRelationUsing('nextLineWorkOrders', static fn(Vehicle $vehicle) => $vehicle->id > 0
    ? $vehicle->hasMany(WorkOrder::class)->orWhereIn('vehicle_id', [1])
    : $vehicle->hasMany(WorkOrder::class)
);
