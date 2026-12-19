<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Models\FactoryPost;
use KnownAttributeFixture\Models\KnownThing;

/**
 * A `class-string<Model>` annotation only bounds `$model`; its default builds a KnownThing at runtime.
 *
 * @extends Factory<FactoryPost>
 */
final class AnnotatedModelFactory extends Factory
{
    /** @var class-string<Model> */
    protected $model = KnownThing::class;

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
