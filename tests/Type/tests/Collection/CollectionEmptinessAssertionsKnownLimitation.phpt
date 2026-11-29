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
 * 1. UNSOUND: for a receiver union, `first()` loses `null` after an `isEmpty()` early return even when one
 *    alternative's `TValue` is nullable, in either union order. Psalm keeps only the assertions every receiver
 *    alternative makes (CallAnalyzer::getCommonAssertions()): the `TValue`-dependent if-false assertions
 *    differ and drop, while the shared if-true `null` stays and its negation strips `null`.
 * 2. `isNotEmpty()` asserts only `count()`: a `TValue` assertion on first()/last() is not common to the
 *    alternatives of a receiver union (`Collection<int, string>|Collection<int, int>`), so first() would
 *    turn into `mixed`; a plain generic class reproduces it. first() therefore stays nullable after the guard.
 * 3. The narrowing survives calls that mutate the collection through another reference: Psalm keeps memoized
 *    method-call results across function calls (rememberPropertyAssignmentsAfterCall). The old
 *    `isEmpty()` -> `null` assertion had the same gap.
 */
final class CollectionEmptinessAssertionsKnownLimitation
{
    /** @param Collection<int, string|null>|EloquentCollection<int, Model> $items */
    public function receiverUnionLosesNull(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Illuminate\Database\Eloquent\Model|string */
    }

    /** @param EloquentCollection<int, Model>|Collection<int, string|null> $items */
    public function reversedReceiverUnionLosesNull(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Illuminate\Database\Eloquent\Model|string */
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
