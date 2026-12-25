--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Known limitations of the `isEmpty()` / `isNotEmpty()` assertions in stubs/common/Support/Collection.phpstub
 * (see the `isEmpty()` docblock there). These pin today's Psalm behaviour; update them when it changes.
 *
 * 1. (Fixed in Psalm 7.43, vimeo/psalm#17415; now a plain regression test.) For a receiver union, `first()` lost
 *    `null` after an `isEmpty()` early return even when one alternative's `TValue` is nullable, in either union
 *    order. The sound result `Model|null|string` is asserted below.
 * 2. The `TValue` assertions of `isNotEmpty()` on first()/last() are not common to the alternatives of a receiver
 *    union (`Collection<int, string>|Collection<int, int>`), so Psalm drops them and first() stays nullable after
 *    the guard; a plain generic class reproduces it (vimeo/psalm#18434).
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
    public function isNotEmptyKeepsFirstNullableForReceiverUnion(Collection $items): void
    {
        if ($items->isNotEmpty()) {
            $_count = $items->count();
            /** @psalm-check-type-exact $_count = int<1, max> */

            $_first = $items->first();
            /** @psalm-check-type-exact $_first = int|null|string */
        }
    }
}
?>
--EXPECTF--
