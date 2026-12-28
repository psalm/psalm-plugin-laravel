<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use IndirectMethodReferencesFixture\Models\Team;

/** @extends Factory<Model> there is no such model */
final class GhostFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

/** @extends Factory<Team> a live model without `HasFactory` */
final class TeamFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
