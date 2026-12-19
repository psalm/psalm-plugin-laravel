<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * A quoted `#[UseModel]` naming another model: this factory builds a KnownThing at runtime.
 *
 * @extends Factory<FactoryPost>
 */
#[UseModel('KnownAttributeFixture\\Models\\KnownThing')]
final class QuotedUseModelFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
