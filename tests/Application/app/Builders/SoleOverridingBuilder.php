<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\SoleOverridingModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Overrides `sole()`, which `soleValue()` reads the model through.
 *
 * @extends Builder<SoleOverridingModel>
 */
final class SoleOverridingBuilder extends Builder
{
    /**
     * @param array<array-key, mixed>|string $columns
     * @return SoleOverridingModel
     */
    #[\Override]
    public function sole($columns = ['*'])
    {
        return parent::sole($columns);
    }
}
