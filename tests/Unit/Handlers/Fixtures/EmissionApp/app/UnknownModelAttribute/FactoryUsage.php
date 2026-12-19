<?php

declare(strict_types=1);

namespace KnownAttributeFixture;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use KnownAttributeFixture\Factories\AnnotatedModelFactory;
use KnownAttributeFixture\Factories\ChildOfOverridingPostFactory;
use KnownAttributeFixture\Factories\DocblockModelFactory;
use KnownAttributeFixture\Factories\FactoryPostFactory;
use KnownAttributeFixture\Factories\HookPostFactory;
use KnownAttributeFixture\Factories\MismatchedModelFactory;
use KnownAttributeFixture\Factories\OverridingPostFactory;
use KnownAttributeFixture\Factories\QuotedModelFactory;
use KnownAttributeFixture\Factories\QuotedUseModelFactory;
use KnownAttributeFixture\Factories\StorePostFactory;
use KnownAttributeFixture\Factories\TraitPostFactory;
use KnownAttributeFixture\Factories\UseModelConstantFactory;
use KnownAttributeFixture\Factories\UseModelFactory;
use KnownAttributeFixture\Factories\UseModelWinsFactory;
use KnownAttributeFixture\Models\ChildFactoryPost;
use KnownAttributeFixture\Models\ConstructedPost;
use KnownAttributeFixture\Models\FactoryPost;
use KnownAttributeFixture\Models\OwnFactoryPost;

/**
 * Model factory attribute maps. Factories build the model with `new $model($attributes)` under
 * `Model::unguarded()`, so every key becomes an attribute. Keys prefixed `typo_factory_` must be
 * flagged; keys prefixed `silent_` must not.
 */

// ---- must flag -------------------------------------------------------------------------------

function factory_creation_maps(): void
{
    FactoryPost::factory()->create(['typo_factory_create' => 1, 'title' => 'x']);
    FactoryPost::factory()->make(['typo_factory_make' => 1]);
    FactoryPost::factory()->createQuietly(['typo_factory_create_quietly' => 1]);
    FactoryPost::factory()->createOne(['typo_factory_create_one' => 1]);
    FactoryPost::factory()->createOneQuietly(['typo_factory_create_one_quietly' => 1]);
    FactoryPost::factory()->makeOne(['typo_factory_make_one' => 1]);
    FactoryPost::factory()->lazy(attributes: ['typo_factory_lazy' => 1]);
}

function factory_insert(): void
{
    FactoryPost::factory()->insert(['typo_factory_insert' => 1]);
}

function factory_creation_lists(array $dynamic): void
{
    FactoryPost::factory()->createMany([['typo_factory_create_many' => 1], ['title' => 'x'], $dynamic]);
    FactoryPost::factory()->createManyQuietly(records: [['typo_factory_create_many_quietly' => 1]]);
    FactoryPost::factory()->makeMany([fn(): array => ['typo_factory_make_many_fn' => 1]]);
}

function factory_states(): void
{
    FactoryPost::factory()->state(['typo_factory_state' => 1])->make();
    FactoryPost::factory()->state(fn(array $attributes): array => ['typo_factory_state_fn' => 1])->make();
    FactoryPost::factory()->prependState(state: ['typo_factory_prepend_state' => 1])->make();
    FactoryPost::factory()->set('typo_factory_set', 1)->make();
}

function factory_sequences(): void
{
    FactoryPost::factory()
        ->count(2)
        ->sequence(['typo_factory_sequence' => 1], fn(): array => ['typo_factory_sequence_fn' => 1])
        ->make();
    FactoryPost::factory()->forEachSequence(['typo_factory_each_sequence' => 1])->make();
    FactoryPost::factory()
        ->crossJoinSequence([['typo_factory_cross_join' => 1], ['title' => 'x']], [['body' => 'y']])
        ->make();
}

function factory_static_entry_points(): void
{
    FactoryPostFactory::new(['typo_factory_new' => 1])->make();
    FactoryPost::factory(['typo_factory_model_state' => 1])->make();
    FactoryPost::factory(3, ['typo_factory_model_count_state' => 1])->make();
    FactoryPost::factory(state: fn(): array => ['typo_factory_model_named_state' => 1])->make();
}

function factory_union_of_counts(bool $many): void
{
    $factory = $many ? FactoryPost::factory()->count(3) : FactoryPost::factory();
    $factory->create(['typo_factory_union_counts' => 1]);
}

/**
 * A receiver typed as the base factory is checked against its TModel.
 *
 * @param Factory<FactoryPost> $factory
 */
function factory_base_receiver(Factory $factory): void
{
    $factory->make(['typo_factory_base' => 1]);
}

/** `modelName()` takes the own `#[UseModel]` and ignores `$model`; a docblocked `$model` is read from source. */
function factory_runtime_model_matches(): void
{
    UseModelWinsFactory::new()->create(['typo_factory_use_model_wins' => 1]);
    DocblockModelFactory::new()->create(['typo_factory_docblock_model' => 1]);
}

/** Negative control for the constructor scan: the plain Model path still checks the model. */
function constructed_model_create_still_flagged(): void
{
    ConstructedPost::create(['typo_ctor_model_create' => 1]);
}

// ---- must stay silent ------------------------------------------------------------------------

function silent_factory_known_keys(): void
{
    FactoryPost::factory()->create([
        'title' => 'x',
        'body' => 'y',
        'silent_property' => 1,
        'silent_accessor' => 1,
    ]);
}

/**
 * @param array<string, mixed>       $attributes
 * @param list<array<string, mixed>> $rest
 */
function silent_factory_non_literal(array $attributes, string $key, array $rest): void
{
    FactoryPost::factory()->create($attributes);
    FactoryPost::factory()->create([$key => 1]);
    FactoryPost::factory()->set($key, 1);
    FactoryPost::factory()->state(function (): array {
        return ['silent_statement_closure' => 1];
    });
    // Variadics are skipped on any unpack or named argument.
    FactoryPost::factory()->sequence(['silent_sequence_spread' => 1], ...$rest);
    FactoryPost::factory()->sequence(foo: ['silent_sequence_named' => 1]);
}

/** Laravel calls no closure for these: a native `array` parameter, or `array_merge()` of inner items. */
function silent_factory_closure_where_laravel_needs_an_array(): void
{
    FactoryPost::factory()->lazy(fn(): array => ['silent_lazy_fn' => 1]);
    FactoryPost::factory()->crossJoinSequence([fn(): array => ['silent_cross_join_fn' => 1]]);
}

/** `modelName()` prefers the factory's own `#[UseModel]` and `$model` over `@extends`. */
function silent_factory_runtime_model_differs(): void
{
    MismatchedModelFactory::new()->create(['silent_model_property_mismatch' => 1]);
    UseModelFactory::new()->create(['silent_use_model_mismatch' => 1]);
    QuotedModelFactory::new()->create(['silent_quoted_model_mismatch' => 1]);
    QuotedUseModelFactory::new()->create(['silent_quoted_use_model_mismatch' => 1]);
    // A constant attribute argument proves no model; an annotated default naming another model.
    UseModelConstantFactory::new()->create(['silent_use_model_constant' => 1]);
    AnnotatedModelFactory::new()->create(['silent_factory_annotated_model' => 1]);
}

/** `store()` runs between make and save. */
function silent_factory_store_override(): void
{
    StorePostFactory::new()->create(['silent_store_override' => 1]);
}

function silent_model_factory_not_for_this_model(): void
{
    // A model declaring its own factory() decides where its arguments go.
    OwnFactoryPost::factory(['silent_model_factory_override' => 1]);
    // The inherited factory builds the parent model.
    ChildFactoryPost::factory(['silent_factory_other_model' => 1]);
}

/** `raw()` returns an array (often a request payload), it never builds a model. */
function silent_factory_raw(): void
{
    FactoryPost::factory()->raw(['silent_raw' => 1]);
}

/**
 * @template TFactoryModel of Model
 *
 * @param Factory<TFactoryModel> $factory
 */
function silent_factory_template(Factory $factory): void
{
    $factory->create(['silent_factory_template' => 1]);
}

/** @param Factory<Model> $factory */
function silent_factory_base_model(Factory $factory): void
{
    $factory->create(['silent_factory_base_model' => 1]);
}

/** @param FactoryPostFactory&\Countable $factory */
function silent_factory_intersection(FactoryPostFactory&\Countable $factory): void
{
    $factory->create(['silent_factory_intersection' => 1]);
}

function silent_factory_overrides(): void
{
    OverridingPostFactory::new()->create(['silent_override_create' => 1]);
    OverridingPostFactory::new(['silent_override_new' => 1])->make(['silent_override_make' => 1]);
    ChildOfOverridingPostFactory::new()->state(['silent_ancestor_override' => 1]);
    TraitPostFactory::new()->create(['silent_trait_override' => 1]);
    HookPostFactory::new()->create(['silent_hook_override' => 1]);
}

function silent_factory_constructed_model(): void
{
    ConstructedPost::factory()->create(['silent_ctor_factory' => 1]);
    ConstructedPost::factory(['silent_ctor_factory_state' => 1]);
}

/** @param array<string, mixed> $state */
function silent_factory_array_count(array $state): void
{
    // The first argument is the state at runtime; the second is ignored.
    FactoryPost::factory($state, ['silent_factory_ignored_state' => 1])->make();
}

function silent_factory_relationships(): void
{
    FactoryPost::factory()
        ->has(FactoryPost::factory(), 'silent_relationship')
        ->hasAttached(FactoryPost::factory(), ['silent_pivot_attached' => 1], 'tags')
        ->for(FactoryPost::factory(), 'author')
        ->make();
}
