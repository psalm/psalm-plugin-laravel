--CONFLICTS--
collection-CollectionNarrowingAfterMutatingCallTest
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;

final class MutatingCallBadge
{
}

/**
 * Pins vimeo/psalm#17414 (fixed by vimeo/psalm#17607 in Psalm 7.45.1): an `isEmpty()` early return narrows
 * `first()` to non-null, but a later call that mutates the collection through another reference (`pop()` in
 * `drain()`) must forget that narrowing.
 *
 * Isolated on purpose: a `Collection` subclass anywhere in the run makes Psalm deep-scan the vendor `Collection`
 * file, which lets Psalm see that `pop()` writes `$this->items` and forget the narrowing even without the fix
 * (Psalm 7.40, vimeo/psalm#17291). The case #17607 fixed has no such subclass, so it needs a run of its own.
 */
final class CollectionNarrowingAfterMutatingCallTest
{
    /** @param Collection<int, MutatingCallBadge> $badges */
    public function narrowingIsForgottenAfterMutationThroughAnotherReference(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        self::drain($badges);

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = MutatingCallBadge|null */
    }

    /** @param Collection<int, MutatingCallBadge> $badges */
    private static function drain(Collection $badges): void
    {
        $badges->pop();
    }
}
?>
--EXPECTF--
