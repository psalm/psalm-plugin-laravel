<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * Overrides a listed creation method (key mapping), so every factory method's keys are unprovable.
 *
 * @extends Factory<FactoryPost>
 */
class OverridingPostFactory extends Factory
{
    protected $model = FactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }

    #[\Override]
    public function create($attributes = [], ?Model $parent = null)
    {
        if (\is_array($attributes) && isset($attributes['headline'])) {
            $attributes['title'] = $attributes['headline'];
            unset($attributes['headline']);
        }

        return parent::create($attributes, $parent);
    }
}
