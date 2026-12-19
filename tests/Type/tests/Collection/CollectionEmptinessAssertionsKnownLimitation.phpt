--CONFLICTS--
collection-CollectionEmptinessAssertionsKnownLimitation
--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class EmptinessLimitBadge
{
}

/**
 * Known limitations of the `isEmpty()` / `isNotEmpty()` assertions in stubs/common/Support/Collection.phpstub
 * (see the `isEmpty()` docblock there). These pin today's Psalm behaviour; update them when it changes.
 *
 * 1. (Fixed in Psalm 7.43, vimeo/psalm#17415; now a plain regression test.) For a receiver union, `first()` lost
 *    `null` after an `isEmpty()` early return even when one alternative's `TValue` is nullable, in either union
 *    order. The sound result `Model|null|string` is asserted below.
 * 2. `isNotEmpty()` asserts only `count()`: a `TValue` assertion on first()/last() is not common to the
 *    alternatives of a receiver union (`Collection<int, string>|Collection<int, int>`), so first() would
 *    turn into `mixed`; a plain generic class reproduces it. first() therefore stays nullable after the guard.
 * 3. The narrowing survives calls that mutate the collection through another reference: Psalm keeps memoized
 *    method-call results across function calls (rememberPropertyAssignmentsAfterCall). The old
 *    `isEmpty()` -> `null` assertion had the same gap. Since Psalm 7.40 (vimeo/psalm#17291) the call forgets them
 *    when Psalm knows `pop()` writes `$this->items`, which it reads from the method body only when the vendor
 *    `Collection` file is deep-scanned, as it is once any analyzed class extends `Collection`. The `--CONFLICTS--`
 *    key keeps this fixture out of the shared run, whose other fixtures declare such subclasses.
 *
 * Fixed upstream by https://github.com/vimeo/psalm/pull/17607 (vimeo/psalm#17414), merged after Psalm 7.45.0.
 *
 * @todo-by >v7.45.0 raise the vimeo/psalm floor to that release, drop the --CONFLICTS-- key and assert the result Psalm then gives in the shared run for limitation 3
 */
final class CollectionEmptinessAssertionsKnownLimitation
{
    /** @param Collection<int, string|null>|EloquentCollection<int, Model> $items */
    public function receiverUnionKeepsNull(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Illuminate\Database\Eloquent\Model|null|string */
    }

    /** @param EloquentCollection<int, Model>|Collection<int, string|null> $items */
    public function reversedReceiverUnionKeepsNull(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Illuminate\Database\Eloquent\Model|null|string */
    }

    /** @param Collection<int, string>|Collection<int, int> $items */
    public function isNotEmptyKeepsFirstUnassertedForReceiverUnion(Collection $items): void
    {
        if ($items->isNotEmpty()) {
            $_count = $items->count();
            /** @psalm-check-type-exact $_count = int<1, max> */

            $_first = $items->first();
            /** @psalm-check-type-exact $_first = int|null|string */
        }
    }

    /** @param Collection<int, EmptinessLimitBadge> $badges */
    public function narrowingSurvivesMutationThroughAnotherReference(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        self::drain($badges);

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = EmptinessLimitBadge */
    }

    /** @param Collection<int, EmptinessLimitBadge> $badges */
    private static function drain(Collection $badges): void
    {
        $badges->pop();
    }
}
?>
--EXPECTF--
