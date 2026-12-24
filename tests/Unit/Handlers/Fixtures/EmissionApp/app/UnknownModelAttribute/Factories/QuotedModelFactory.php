<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\Article;

/**
 * A quoted `$model` naming another model: this factory builds a KnownThing at runtime.
 *
 * @extends Factory<Article>
 */
final class QuotedModelFactory extends Factory
{
    protected $model = '\\KnownAttributeFixture\\Models\\KnownThing';

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
