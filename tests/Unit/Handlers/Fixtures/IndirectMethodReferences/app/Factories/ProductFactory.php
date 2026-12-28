<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Models\Product;

/** @extends Factory<Product> */
final class ProductFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    public function outOfStock(): static
    {
        return $this->state(['stock' => 0]);
    }
}
