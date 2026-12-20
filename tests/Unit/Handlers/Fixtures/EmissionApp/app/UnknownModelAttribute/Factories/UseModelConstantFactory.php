<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\Article;
use KnownAttributeFixture\Models\KnownThing;

/**
 * `modelName()` takes `#[UseModel]` (a KnownThing) over the matching `$model`; the constant argument is
 * not readable, so it proves no model.
 *
 * @extends Factory<Article>
 */
#[UseModel(self::TARGET)]
final class UseModelConstantFactory extends Factory
{
    private const TARGET = KnownThing::class;

    protected $model = Article::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
