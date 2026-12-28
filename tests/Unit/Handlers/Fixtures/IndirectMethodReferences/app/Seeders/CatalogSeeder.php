<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Seeders;

use Illuminate\Database\Seeder;
use IndirectMethodReferencesFixture\Models\Blog\Comment;
use IndirectMethodReferencesFixture\Models\Product;
use IndirectMethodReferencesFixture\Models\Variant;

/** Names the models only: a `factory()` call would name the factory in its return type. */
final class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        \assert(\class_exists(Product::class) && \class_exists(Variant::class) && \class_exists(Comment::class));
    }
}
