<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;
use KnownAttributeFixture\Models\KnownThing;

/**
 * `modelName()` reads `$model` before `@extends`, so this factory builds a KnownThing at runtime.
 *
 * @extends Factory<FactoryPost>
 */
final class MismatchedModelFactory extends Factory
{
    protected $model = KnownThing::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
