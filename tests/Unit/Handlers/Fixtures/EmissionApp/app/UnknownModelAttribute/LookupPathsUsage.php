<?php

declare(strict_types=1);

namespace KnownAttributeFixture;

use Illuminate\Database\Eloquent\Builder;
use KnownAttributeFixture\Models\Author;
use KnownAttributeFixture\Models\HiddenBuilderPost;
use KnownAttributeFixture\Models\KnownThing;
use KnownAttributeFixture\Models\LookupPost;
use KnownAttributeFixture\Models\OwnLookupPost;
use KnownAttributeFixture\Models\Post;
use KnownAttributeFixture\Models\VirtualTag;

/**
 * Lookup calls that create the model from two maps (#2347). Same `typo_` / `silent_` key convention as
 * CreationPathsUsage.php.
 */

// ---- must flag -------------------------------------------------------------------------------

function lookup_static(string $title): void
{
    Post::updateOrCreate(['typo_static_attributes' => $title], ['typo_static_values' => $title]);
    Post::incrementOrCreate(['typo_static_increment' => $title], 'typo_static_column');
}

function lookup_model_instance(Post $post): void
{
    $post->firstOrCreate(['typo_instance_attributes' => 1]);
}

/** @param Builder<KnownThing> $builder */
function lookup_builder(Builder $builder): void
{
    $builder->firstOrNew(['typo_new_attributes' => 1], ['typo_new_values' => 1]);
    $builder->firstOrCreate(['typo_first_attributes' => 1], ['typo_first_values' => 1]);
    $builder->createOrFirst(['typo_create_attributes' => 1], ['typo_create_values' => 1]);
    $builder->updateOrCreate(['typo_update_attributes' => 1], ['typo_update_values' => 1]);
    $builder->incrementOrCreate(['typo_increment_attributes' => 1], 'typo_increment_column', 1, 1, ['typo_increment_extra' => 1]);
}

function lookup_relation(Author $author): void
{
    $author->posts()->updateOrCreate(['typo_relation_attributes' => 1], ['typo_relation_values' => 1]);
    // Laravel declares it on the relation from 13.35; older releases forward it to the builder (declined).
    $author->posts()->incrementOrCreate(['title' => 'x'], 'typo_relation_column', extra: ['typo_relation_extra' => 1]);
}

function lookup_named_arguments(): void
{
    KnownThing::query()->updateOrCreate(values: ['typo_named_values' => 1], attributes: ['typo_named_attributes' => 1]);
}

/** Only the closure is skipped, not the lookup map beside it. */
function lookup_closure_values(): void
{
    KnownThing::query()->firstOrCreate(['typo_beside_closure' => 1], fn(): array => ['silent_arrow_values' => 1]);
}

/** A builder overriding only a lookup method still creates through Laravel's own create(). */
function lookup_override_keeps_create_checked(): void
{
    LookupPost::query()->create(['typo_create_beside_lookup_override' => 1]);
}

/** The builder runs its own lookup method, never the one the model declares. */
function lookup_model_override_keeps_builder_checked(): void
{
    OwnLookupPost::query()->updateOrCreate(['typo_builder_beside_model_override' => 1]);
}

// ---- must stay silent ------------------------------------------------------------------------

/** @param array<string, mixed> $values */
function silent_lookup_clean_calls(Author $author, array $values): void
{
    Post::updateOrCreate(['id' => 1], ['title' => 'x', 'body' => 'y']);
    Post::firstOrNew(['title' => 'x'], $values);
    Post::query()->incrementOrCreate(['title' => 'x'], 'author_id', 1, 1, ['body' => 'y']);
    Post::query()->incrementOrCreate(['title' => 'x']);
    $author->posts()->firstOrCreate(['title' => 'x'], ['body' => 'y']);
}

function silent_lookup_query_only_keys(): void
{
    Post::firstOrCreate(['silent_table.title' => 'x', 'body->silent_path' => 'y']);
    Post::firstOrCreate([['silent_condition', '=', 'x']]);
    Post::query()->incrementOrCreate(['title' => 'x'], 'silent_table.author_id', 1, 1, ['silent_table.body' => 'y']);
}

function silent_lookup_closure_values(): void
{
    KnownThing::query()->firstOrCreate(['name' => 'x'], function (): array {
        return ['silent_closure_values' => 1];
    });
}

function silent_lookup_belongs_to_many(Post $post): void
{
    // The lookup runs on a query joined with the pivot table.
    $post->tags()->firstOrCreate(['silent_btm_attributes' => 1], ['silent_btm_values' => 1]);
}

function silent_lookup_userland_overrides(): void
{
    LookupPost::query()->updateOrCreate(['silent_builder_override' => 1]);
    LookupPost::updateOrCreate(['silent_static_builder_override' => 1]);
    HiddenBuilderPost::updateOrCreate(['silent_hidden_builder' => 1]);
    OwnLookupPost::updateOrCreate(['silent_model_override' => 1]);
    VirtualTag::updateOrCreate(['custom_fields' => [1]]);
}
