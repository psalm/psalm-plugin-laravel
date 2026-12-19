<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\OwnFactoryArticle;

/** @extends Factory<OwnFactoryArticle> */
final class OwnFactoryArticleFactory extends Factory
{
    protected $model = OwnFactoryArticle::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
