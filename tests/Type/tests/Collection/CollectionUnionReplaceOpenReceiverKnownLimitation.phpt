--FILE--
<?php declare(strict_types=1);

/**
 * Known limitation of the `union()`/`replace()` conditional return in stubs/common/Support/Collection.phpstub
 * (see docs/contributing/decisions.md, "`diff()`/`intersect()` inputs are widened; `union()`/`replace()` widen
 * the result"). This pins today's Psalm behaviour; update it when it changes.
 *
 * A collection built from literals (`collect(['abc'])`) holds open type variables, and Psalm accepts any input
 * as fitting one, so the condition picks `static` and the foreign value is lost: Laravel returns [1] (replace()
 * overwrites key 0, so first() is 1, not 'abc') and [0 => 'abc', 2 => 1] here. Laravel's own `iterable<TKey, TValue>` param loses it the same way, so this is not
 * worse than without the override. A receiver with declared templates widens (`CollectionDiffIntersectUnionReplaceTest`).
 */
function open_receiver_keeps_its_literal_types(): void
{
    $_first = collect(['abc'])->replace([1])->first();
    /** @psalm-check-type-exact $_first = 'abc'|null */
    $_all = collect(['abc'])->union([2 => 1])->all();
    /** @psalm-check-type-exact $_all = array<0, 'abc'> */
}
?>
--EXPECTF--
