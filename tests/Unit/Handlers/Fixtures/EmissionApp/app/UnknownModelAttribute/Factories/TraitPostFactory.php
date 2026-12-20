<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Factories\Concerns\MapsFactoryKeys;
use KnownAttributeFixture\Models\Article;

/** @extends Factory<Article> */
final class TraitPostFactory extends Factory
{
    use MapsFactoryKeys;

    protected $model = Article::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
