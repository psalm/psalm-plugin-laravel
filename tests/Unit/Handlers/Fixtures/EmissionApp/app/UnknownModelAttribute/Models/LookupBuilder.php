<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * Overrides a lookup method only: Laravel's `updateOrCreate()` goes through it, `create()` does not.
 *
 * @extends Builder<LookupPost>
 */
final class LookupBuilder extends Builder
{
    #[\Override]
    public function firstOrCreate(array $attributes = [], \Closure|array $values = [])
    {
        if (isset($attributes['headline'])) {
            $attributes['title'] = $attributes['headline'];
            unset($attributes['headline']);
        }

        return parent::firstOrCreate($attributes, $values);
    }
}
