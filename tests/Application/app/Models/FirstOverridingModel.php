<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\FirstOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $label
 */
#[UseEloquentBuilder(FirstOverridingBuilder::class)]
final class FirstOverridingModel extends Model
{
    protected $table = 'first_overriding_models';
}
