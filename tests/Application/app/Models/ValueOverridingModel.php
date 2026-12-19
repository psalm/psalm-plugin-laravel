<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\ValueOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * Model whose custom builder overrides `value()`, and whose accessor returns `static`.
 *
 * @property int $id
 * @property int $status
 * @property string $label
 */
#[UseEloquentBuilder(ValueOverridingBuilder::class)]
final class ValueOverridingModel extends Model
{
    protected $table = 'value_overriding_models';

    public function getParentAttribute(): static
    {
        return $this;
    }
}
