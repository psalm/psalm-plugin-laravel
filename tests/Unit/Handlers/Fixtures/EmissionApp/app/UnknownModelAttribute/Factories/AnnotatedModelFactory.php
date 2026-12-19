<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * A `class-string<Model>` annotation on `$model` is the generic bound, not another model.
 *
 * @extends Factory<FactoryPost>
 */
final class AnnotatedModelFactory extends Factory
{
    /** @var class-string<Model> */
    protected $model = FactoryPost::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
