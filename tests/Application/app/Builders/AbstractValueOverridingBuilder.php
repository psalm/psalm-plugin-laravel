<?php

declare(strict_types=1);

namespace App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic builder overriding `value()`, attached through #[UseEloquentBuilder] on an abstract base model.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
class AbstractValueOverridingBuilder extends Builder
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
