<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Declares its own `$relationResolvers` slot, so Laravel never consults the map `Model` registrations land in. */
final class OwnRegistryModel extends Model
{
    /** @var array<string, array<string, \Closure>> */
    protected static $relationResolvers = [];
}
