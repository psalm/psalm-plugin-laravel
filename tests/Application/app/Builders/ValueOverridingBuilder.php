<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\ValueOverridingModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Overrides `value()` so a read through it is no longer Laravel's attribute read of the first model.
 *
 * @extends Builder<ValueOverridingModel>
 */
final class ValueOverridingBuilder extends Builder
{
    /**
     * @param \Illuminate\Contracts\Database\Query\Expression|string $column
     * @return int
     */
    #[\Override]
    public function value($column)
    {
        return 1;
    }
}
