<?php
// psalm-tester: requires laravel/framework >=12.50.0
declare(strict_types=1);

use Illuminate\Support\Arr;
use function Psalm\Testing\assertType;

/**
 * Arr::toCssClasses() (what Blade's `@class([...])` compiles to) skips falsy string-key
 * constraints at runtime, and `implode()` turns a `null` list item into an empty segment,
 * so a nullable item or a nullable string-key constraint is valid input, although Laravel's
 * docblock rejects it since 12.50.0.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1775
 */

// --- positive: a nullable list item (the `@class(['col-start-2', $maybe])` shape) ---

function test_nullable_list_item(?string $maybe): void
{
    $_result = Arr::toCssClasses(['col-start-2 bg-inherit', $maybe]);
    assertType('string', $_result);
}

// --- positive: a nullable string-key constraint ---

function test_nullable_constraint(?string $maybe): void
{
    Arr::toCssClasses(['tab', 'is-active' => $maybe]);
}

// --- negative: the widening is `null` only, not `mixed` ---

function test_object_item_still_rejected(): void
{
    Arr::toCssClasses([new \stdClass()]); // error: InvalidArgument "Argument 1 of Illuminate\Support\Arr::toCssClasses expects array<array-key, bool|int|null|string>|string, but list{stdClass} provided"
}

function test_array_item_still_rejected(): void
{
    Arr::toCssClasses(['a' => ['nested']]); // error: InvalidArgument "Argument 1 of Illuminate\Support\Arr::toCssClasses expects array<array-key, bool|int|null|string>|string, but array{a: list{'nested'}} provided"
}
?>
