<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Factories\Concerns\MapsFactoryKeys;
use KnownAttributeFixture\Models\FactoryPost;

/** @extends Factory<FactoryPost> */
final class TraitPostFactory extends Factory
{
    use MapsFactoryKeys;

    protected $model = FactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
