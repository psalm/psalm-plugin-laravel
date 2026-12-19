<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\AliasedValueBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $label
 */
#[UseEloquentBuilder(AliasedValueBuilder::class)]
final class AliasedValueModel extends Model
{
    protected $table = 'aliased_value_models';
}
