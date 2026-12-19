<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\ConstructedPost;

/** @extends Factory<ConstructedPost> */
final class ConstructedPostFactory extends Factory
{
    protected $model = ConstructedPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
