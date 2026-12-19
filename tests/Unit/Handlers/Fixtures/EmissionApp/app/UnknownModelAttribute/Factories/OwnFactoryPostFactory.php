<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\OwnFactoryPost;

/** @extends Factory<OwnFactoryPost> */
final class OwnFactoryPostFactory extends Factory
{
    protected $model = OwnFactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
