--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Support\LazyCollection;
use Illuminate\Support\Stringable;

/**
 * Known limitation: these methods read func_get_args() but forward it to a fixed-arity method, so PHP silently
 * discards the extra arguments (`$lazy->merge([2], [3])` never merges `[3]`). Psalm 7.48+ takes any number of
 * arguments for a vendor method that calls func_get_args() (vimeo/psalm#18012), and a stub cannot declare a
 * fixed arity over it, so TooManyArguments is not reported.
 */

/** @param LazyCollection<int, string> $c */
function audit_lazy_merge_discards_extras(LazyCollection $c): void
{
    $c->merge([], []);
}

/** @param LazyCollection<int, string> $c */
function audit_lazy_diff_discards_extras(LazyCollection $c): void
{
    $c->diff([], []);
}

/** @param LazyCollection<int, string> $c */
function audit_lazy_intersect_discards_extras(LazyCollection $c): void
{
    $c->intersect([], []);
}

/** @param LazyCollection<int, string> $c */
function audit_lazy_union_discards_extras(LazyCollection $c): void
{
    $c->union([], []);
}

function audit_stringable_trim_discards_extras(Stringable $s): void
{
    $s->trim(', ', 'x', 'y');
}

function audit_stringable_ltrim_discards_extras(Stringable $s): void
{
    $s->ltrim(', ', 'x', 'y');
}

function audit_stringable_rtrim_discards_extras(Stringable $s): void
{
    $s->rtrim(', ', 'x', 'y');
}
?>
--EXPECTF--
