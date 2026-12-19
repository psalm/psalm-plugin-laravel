<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * An annotated `$model`: its default cannot be read through the annotation, so it proves no model.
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
