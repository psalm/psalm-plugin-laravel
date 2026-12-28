<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Models\Orphan;

/** @extends Factory<Orphan> */
final class OrphanFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
