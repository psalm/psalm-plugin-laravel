<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\FirstOverridingModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Overrides `first()`, which `value()` and `valueOrFail()` read the model through.
 *
 * @extends Builder<FirstOverridingModel>
 */
final class FirstOverridingBuilder extends Builder
{
    /**
     * @param array<array-key, mixed>|string $columns
     * @return FirstOverridingModel|null
     */
    #[\Override]
    public function first($columns = ['*'])
    {
        return parent::first($columns);
    }
}
