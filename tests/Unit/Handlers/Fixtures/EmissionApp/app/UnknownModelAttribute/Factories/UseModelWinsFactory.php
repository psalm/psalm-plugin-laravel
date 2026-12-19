<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\Article;
use KnownAttributeFixture\Models\KnownThing;

/**
 * `modelName()` takes the own `#[UseModel]` and ignores the stale `$model`, so it builds an Article.
 *
 * @extends Factory<Article>
 */
#[UseModel(Article::class)]
final class UseModelWinsFactory extends Factory
{
    protected $model = KnownThing::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
