<?php

declare(strict_types=1);

namespace App\Collections;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Collection that overrides `loadAggregate()`, which `Model::loadAggregate()` runs through
 * (`newCollection([$this])->loadAggregate()`).
 *
 * @template TKey of array-key
 * @template TModel of Model
 * @extends Collection<TKey, TModel>
 */
final class AggregateOverridingCollection extends Collection
{
    /** @inheritDoc */
    #[\Override]
    public function loadAggregate($relations, $column, $function = null)
    {
        parent::loadAggregate($relations, $column, $function);

        return $this;
    }
}
