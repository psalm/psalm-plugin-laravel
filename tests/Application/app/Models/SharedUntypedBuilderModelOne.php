<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\SharedUntypedBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class SharedUntypedBuilderModelOne extends Model
{
    use SoftDeletes;

    protected $table = 'shared_untyped_builder_model_one';

    protected static string $builder = SharedUntypedBuilder::class;

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
