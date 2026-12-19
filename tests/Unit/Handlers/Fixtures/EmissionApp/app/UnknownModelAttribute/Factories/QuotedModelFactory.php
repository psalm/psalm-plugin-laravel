<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * A quoted `$model` naming another model: this factory builds a KnownThing at runtime.
 *
 * @extends Factory<FactoryPost>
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
