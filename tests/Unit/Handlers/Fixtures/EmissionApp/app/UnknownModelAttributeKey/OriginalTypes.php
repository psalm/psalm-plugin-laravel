<?php

declare(strict_types=1);

namespace AttributeKeyFixture;

use AttributeKeyFixture\Models\DeclaredPropertyModel;
use AttributeKeyFixture\Models\Item;
use AttributeKeyFixture\Models\Post;
use AttributeKeyFixture\Models\RawAttributesOverrideModel;
use AttributeKeyFixture\Models\TransformOverrideModel;
use AttributeKeyFixture\Models\ValueOverrideModel;

/** `getOriginal('key')` is the read type of `$model->key`, or null when the key was never loaded. */
final class OriginalTypes
{
    public function typed(Item $item): void
    {
        $read = $item->name;
        /** @psalm-check-type-exact $read = string */
        $original = $item->getOriginal('name');
        /** @psalm-check-type-exact $original = string|null */

        $read = $item->id;
        /** @psalm-check-type-exact $read = int */
        $original = $item->getOriginal('id');
        /** @psalm-check-type-exact $original = int|null */

        $read = $item->created_at;
        /** @psalm-check-type-exact $read = \Carbon\CarbonImmutable|null */
        $original = $item->getOriginal('created_at');
        /** @psalm-check-type-exact $original = \Carbon\CarbonImmutable|null */

        $read = $item->display_name;
        /** @psalm-check-type-exact $read = string */
        $original = $item->getOriginal('display_name');
        /** @psalm-check-type-exact $original = string|null */

        $read = $item->legacy_label;
        /** @psalm-check-type-exact $read = string */
        $original = $item->getOriginal('legacy_label');
        /** @psalm-check-type-exact $original = string|null */

        $read = $item->score;
        /** @psalm-check-type-exact $read = int<0, 5> */
        $original = $item->getOriginal('score');
        /** @psalm-check-type-exact $original = int<0, 5>|null */
    }

    /** @psalm-suppress UnknownModelAttribute */
    public function stayMixed(Item $item, string $dynamic): void
    {
        $original = $item->getOriginal('name', 'fallback');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('name', default: 'fallback');
        /** @psalm-check-type-exact $original = mixed */
        // An encrypted cast reads as mixed: `mixed|null` would only add PossiblyNull* issues.
        $original = $item->getOriginal('email');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal($dynamic);
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('data.nested');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('0');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('no_such_key');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('posts');
        /** @psalm-check-type-exact $original = mixed */
        $original = $item->getOriginal('posts_count');
        /** @psalm-check-type-exact $original = mixed */
        $all = $item->getOriginal();
        /** @psalm-check-type-exact $all = array<string, mixed> */
    }

    public function noModelOverride(Post $post): void
    {
        $original = $post->getOriginal('title');
        /** @psalm-check-type-exact $original = string|null */
    }

    /** A model overriding the transform, snapshot or read path may type the value differently. */
    public function overridden(
        TransformOverrideModel $transform,
        RawAttributesOverrideModel $snapshot,
        ValueOverrideModel $value,
        DeclaredPropertyModel $declared,
    ): void {
        $original = $transform->getOriginal('label');
        /** @psalm-check-type-exact $original = mixed */
        $original = $snapshot->getOriginal('label');
        /** @psalm-check-type-exact $original = mixed */
        $original = $value->getOriginal('label');
        /** @psalm-check-type-exact $original = mixed */
        // A declared PHP property shadows the attribute on a read.
        $original = $declared->getOriginal('label');
        /** @psalm-check-type-exact $original = mixed */
    }

    /**
     * A read type of `mixed` leaves the stub's `mixed` alone: `mixed|null` would add PossiblyNull* issues
     * here. `@psalm-check-type-exact` cannot tell the two apart, so this call site can.
     *
     * @psalm-suppress MixedArgument
     */
    public function mixedRead(Item $item): int
    {
        return \strlen($item->getOriginal('email'));
    }
}
