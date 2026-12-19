<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * Laravel 8's `make:factory` stub shape: a docblocked `$model` naming the bound model.
 *
 * @extends Factory<FactoryPost>
 */
final class DocblockModelFactory extends Factory
{
    /** @var string */
    protected $model = FactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
