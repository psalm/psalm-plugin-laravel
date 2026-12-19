<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Custom builder that declares its own `select()`, which `Collection::loadAggregate()` calls on the owner model's
 * query before `withAggregate()`: Laravel's reaches the base query through `__call()` and returns the builder itself.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class SelectOverridingBuilder extends Builder
{
    /**
     * @param array<array-key, mixed>|mixed $columns
     * @return $this
     */
    public function select($columns = ['*']): static
    {
        $this->query->select($columns);

        return $this;
    }
}
