<?php

declare(strict_types=1);

namespace AttributeKeyFixture;

use AttributeKeyFixture\Models\CustomDirtyModel;
use AttributeKeyFixture\Models\DocumentedRelationModel;
use AttributeKeyFixture\Models\Item;
use AttributeKeyFixture\Models\Post;
use AttributeKeyFixture\Models\VirtualReadModel;

/** Every `typo_*` key is reported once; every other key, and every `silent_*` one, must stay silent. */
final class KeyUsage
{
    /** @param list<string> $names */
    public function reads(Item $item, string $dynamic, array $names): void
    {
        $item->getOriginal('typo_original');
        $item->getOriginal('typo_original_default', 'fallback');
        $item->isDirty('typo_dirty');
        $item->isDirty(['name', 'typo_dirty_list']);
        $item->isDirty('name', 'typo_dirty_variadic');
        $item->isClean('typo_clean');
        $item->wasChanged('typo_changed');
        $item->wasChanged(attributes: ['typo_changed_named']);
        $item->getOriginal('typo_nope_count');
        // A relation is never a dirty or original attribute.
        $item->isDirty('posts');

        // getAttribute() / setAttribute() are how raw select aliases and virtual attributes are reached.
        $item->getAttribute('silent_get_typo');
        $item->getAttribute('total');
        $item->setAttribute('silent_virtual_flag', true);

        // Known: column, cast, both accessor styles, @property, aggregates, a JSON path.
        $item->getOriginal('name');
        $item->getOriginal('created_at');
        $item->getOriginal('display_name');
        $item->getOriginal('legacy_label');
        $item->getOriginal('score');
        $item->getOriginal('posts_count');
        $item->getOriginal('posts_exists');
        $item->getOriginal('posts_sum_id');
        $item->getOriginal('name->nested');
        $item->getOriginal('email');
        $item->getOriginal('email', null);
        $item->isDirty();
        $item->isDirty('name');
        $item->isDirty(['name', 'email']);
        $item->isDirty('name', 'email');
        $item->isClean('display_name');
        $item->wasChanged('posts_count');
        $item->wasChanged(['score']);

        // Laravel walks a dotted getOriginal() key and returns the whole array for '' and '0'.
        $item->getOriginal('options.silent_theme');
        $item->getOriginal('0');
        $item->getOriginal('');

        // Not provable: non-literal keys, an unpacked list, a spread or keyed list, a non-literal element.
        $item->getOriginal($dynamic);
        $item->isDirty($dynamic);
        $item->isDirty($names);
        $item->isDirty(...$names);
        $item->isDirty([$dynamic, 'name']);
        $item->isDirty(['name', ...$names, 'silent_spread_list']);
        $item->isDirty(['pick' => 'silent_keyed_list', ...$names]);
        $item->wasChanged(...[$dynamic]);
    }

    public function declined(Post $post, VirtualReadModel $virtual, CustomDirtyModel $dirty, DocumentedRelationModel $documented): void
    {
        // A relation documented with `@property-read` is still not a stored attribute.
        $documented->isDirty('things');

        // A pivot / `as()` name is a loaded relation on the related model of a many-to-many result.
        $related = $post->tags()->firstOrFail();
        $related->isDirty('pivot');
        $related->isDirty('silent_intersection_dirty');

        // A userland override can serve or rename keys, and only silences the methods that run through it.
        $virtual->getOriginal('silent_trait_override');
        $virtual->isDirty('typo_trait_override_dirty');
        $dirty->isDirty('virtual');
        $dirty->isClean('silent_dirty_override');
        $dirty->wasChanged('typo_other_hook');
        $dirty->getOriginal('typo_original_on_dirty_model');
    }
}
