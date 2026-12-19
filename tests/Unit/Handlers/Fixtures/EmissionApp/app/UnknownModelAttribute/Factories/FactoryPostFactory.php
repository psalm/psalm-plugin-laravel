<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use KnownAttributeFixture\Models\FactoryPost;

/** @extends Factory<FactoryPost> */
class FactoryPostFactory extends Factory
{
    protected $model = FactoryPost::class;

    /** `definition()` maps are not checked. */
    #[\Override]
    public function definition(): array
    {
        return ['title' => 'x', 'body' => 'y', 'silent_definition' => 1];
    }

    public function published(): static
    {
        return $this->state(['typo_factory_this_state' => 1]);
    }

    public static function drafted(): static
    {
        return static::new(['typo_factory_static_new' => 1]);
    }
}
