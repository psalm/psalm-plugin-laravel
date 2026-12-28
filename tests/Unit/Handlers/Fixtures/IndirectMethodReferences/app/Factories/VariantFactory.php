<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Models\Variant;

/** @extends Factory<Variant> */
final class VariantFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
