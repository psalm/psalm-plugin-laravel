<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\SoleOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $label
 */
#[UseEloquentBuilder(SoleOverridingBuilder::class)]
final class SoleOverridingModel extends Model
{
    protected $table = 'sole_overriding_models';
}
