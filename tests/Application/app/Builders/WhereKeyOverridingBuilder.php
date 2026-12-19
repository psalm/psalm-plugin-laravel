<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Custom builder that overrides `whereKey()`, which `Collection::loadAggregate()` calls on the owner model's query
 * before `withAggregate()`. A plain `withCount()` on the builder itself never calls it.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class WhereKeyOverridingBuilder extends Builder
{
    /** @inheritDoc */
    #[\Override]
    public function whereKey($id)
    {
        parent::whereKey($id);

        return $this;
    }
}
