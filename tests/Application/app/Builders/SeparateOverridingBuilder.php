<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\SeparateBuilderModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * A builder for a model whose registered builder is the plain one: it overrides `first()`, which
 * `valueOrFail()` reads the model through.
 *
 * @extends Builder<SeparateBuilderModel>
 */
final class SeparateOverridingBuilder extends Builder
{
    /**
     * @param array<array-key, mixed>|string $columns
     * @return SeparateBuilderModel|null
     */
    #[\Override]
    public function first($columns = ['*'])
    {
        return parent::first($columns);
    }
}
