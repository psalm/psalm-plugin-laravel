<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;
use KnownAttributeFixture\Models\KnownThing;

/**
 * `modelName()` reads `#[UseModel]` before `@extends`, so this factory builds a KnownThing at runtime.
 *
 * @extends Factory<FactoryPost>
 */
#[UseModel(KnownThing::class)]
final class UseModelFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
