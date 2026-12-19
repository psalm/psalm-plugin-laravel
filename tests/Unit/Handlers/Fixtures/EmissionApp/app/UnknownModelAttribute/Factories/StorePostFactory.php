<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use KnownAttributeFixture\Models\FactoryPost;

/**
 * Overrides `store()`, which runs between make and save.
 *
 * @extends Factory<FactoryPost>
 */
final class StorePostFactory extends Factory
{
    /** @param Collection<int, FactoryPost> $results */
    #[\Override]
    protected function store(Collection $results)
    {
        $results->each(static function (FactoryPost $post): void {
            unset($post->headline);
        });

        parent::store($results);
    }

    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
