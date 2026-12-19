<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * Overrides the `newModel()` hook every creation method builds the model through.
 *
 * @extends Factory<FactoryPost>
 */
final class HookPostFactory extends Factory
{
    protected $model = FactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @param array<string, mixed> $attributes */
    #[\Override]
    public function newModel(array $attributes = [])
    {
        unset($attributes['headline']);

        return parent::newModel($attributes);
    }
}
