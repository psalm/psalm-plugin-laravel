<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasRelationships;
use Illuminate\Database\Eloquent\Model;

/** Uses `HasRelationships` again: a trait's static property is per using class, so `$relationResolvers` is its own. */
final class TraitRegistryModel extends Model
{
    use HasRelationships;
}
