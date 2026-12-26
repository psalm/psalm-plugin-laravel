--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class IsNotEmptyBadge
{
    public int $type = 1;
}

final class IsNotEmptyOtherBadge
{
    public int $type = 2;
}

/**
 * `isEmpty()` narrows `first()` (null when empty, non-null `TValue` otherwise); `isNotEmpty()` narrows `first()`,
 * `last()` and `count()`.
 *
 * The stub keeps exactly one if-true and one if-false assertion on `isEmpty()`, both on `first()`:
 * vimeo/psalm#9994 drops the if-false assertions of a method with several method-call assertions,
 * and a missing if-true half lets Laravel's `@phpstan-assert-if-true null $this->last()` merge in.
 * The if-false type is `(TValue is null ? mixed : TValue)`: Psalm also applies the negated if-true `null` to the
 * else branch, so a plain `TValue` would turn `int|null` into `int`. A nullable `TValue` therefore stays nullable
 * (sound, not narrowed).
 * `$first->type` on the narrowed value proves the class templates resolve (an unresolved template
 * once leaked from a negated assertion and surfaced as a non-object property fetch).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2166
 */
final class CollectionEmptinessAssertionsTest
{
    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstAfterIsEmptyEarlyReturn(Collection $badges): int
    {
        if ($badges->isEmpty()) {
            return 0;
        }

        $first = $badges->first();
        /** @psalm-check-type-exact $first = IsNotEmptyBadge */

        return $first->type;
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstInsideIsEmptyBranch(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            $_first = $badges->first();
            /** @psalm-check-type-exact $_first = null */
        }
    }

    /** @param Collection<int, class-string<IsNotEmptyBadge>> $classes */
    public function classStringIsNullInsideIsEmptyBranch(Collection $classes): void
    {
        if ($classes->isEmpty()) {
            $_first = $classes->first();
            /** @psalm-check-type-exact $_first = null */
        }
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function unionValueAfterIsEmptyEarlyReturn(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = IsNotEmptyBadge|IsNotEmptyOtherBadge */
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge|null> $badges */
    public function nullableUnionValueAfterIsEmptyEarlyReturn(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = IsNotEmptyBadge|IsNotEmptyOtherBadge|null */
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function countAfterIsNotEmpty(Collection $badges): int
    {
        if ($badges->isNotEmpty()) {
            $count = $badges->count();
            /** @psalm-check-type-exact $count = int<1, max> */

            return $count;
        }

        return 0;
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstLastAfterIsNotEmpty(Collection $badges): int
    {
        if ($badges->isNotEmpty()) {
            $first = $badges->first();
            /** @psalm-check-type-exact $first = IsNotEmptyBadge */

            $last = $badges->last();
            /** @psalm-check-type-exact $last = IsNotEmptyBadge */

            return $first->type + $last->type;
        }

        return 0;
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentFirstLastAfterIsNotEmpty(EloquentCollection $customers): void
    {
        if ($customers->isNotEmpty()) {
            $_first = $customers->first();
            /** @psalm-check-type-exact $_first = Customer */

            $_last = $customers->last();
            /** @psalm-check-type-exact $_last = Customer */
        }
    }

    /** @param Collection<int, int|null> $numbers */
    public function nullableValueStaysNullableAroundIsNotEmpty(Collection $numbers): void
    {
        if ($numbers->isNotEmpty()) {
            $_first = $numbers->first();
            /** @psalm-check-type-exact $_first = int|null */

            $_last = $numbers->last();
            /** @psalm-check-type-exact $_last = int|null */
        } else {
            $_first = $numbers->first();
            /** @psalm-check-type-exact $_first = int|null */
        }
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function unionValueKeepsFullUnionAfterIsNotEmpty(Collection $badges): void
    {
        if ($badges->isNotEmpty()) {
            $_first = $badges->first();
            /** @psalm-check-type-exact $_first = IsNotEmptyBadge|IsNotEmptyOtherBadge */
        }
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstOrNullAfterIsNotEmpty(Collection $badges): ?IsNotEmptyBadge
    {
        return $badges->isNotEmpty() ? $badges->first() : null;
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function firstLastAfterNegatedIsNotEmptyEarlyReturn(Collection $badges): void
    {
        if (! $badges->isNotEmpty()) {
            return;
        }

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = IsNotEmptyBadge|IsNotEmptyOtherBadge */

        $_last = $badges->last();
        /** @psalm-check-type-exact $_last = IsNotEmptyBadge|IsNotEmptyOtherBadge */
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollectionReceiver(EloquentCollection $customers): void
    {
        if ($customers->isEmpty()) {
            return;
        }

        $_first = $customers->first();
        /** @psalm-check-type-exact $_first = Customer */
    }

    /** @param Collection<int, IsNotEmptyBadge|null> $badges */
    public function nullableValueStaysNullable(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
        /** @psalm-check-type-exact $_first = IsNotEmptyBadge|null */
    }

    /** @param Collection<int, int|null> $numbers */
    public function nullableIntStaysNullable(Collection $numbers): void
    {
        if ($numbers->isEmpty()) {
            return;
        }

        $_first = $numbers->first();
        /** @psalm-check-type-exact $_first = int|null */
    }

    /** @param Collection<int, int|string|null> $values */
    public function nullableScalarUnionStaysNullable(Collection $values): void
    {
        if ($values->isEmpty()) {
            return;
        }

        $_first = $values->first();
        /** @psalm-check-type-exact $_first = int|string|null */
    }

    /** @param Collection<int, int|string> $values */
    public function nonNullScalarUnionIsKeptWhole(Collection $values): void
    {
        if ($values->isEmpty()) {
            return;
        }

        $_first = $values->first();
        /** @psalm-check-type-exact $_first = int|string */
    }

    /** @param Collection<int, IsNotEmptyBadge|null> $badges */
    public function nullableValueIsNullInsideIsEmptyBranch(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            $_first = $badges->first();
            /** @psalm-check-type-exact $_first = null */
        }
    }

    /** @param Collection<int, array{x: int}|null> $items */
    public function nullableShapeStaysNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = array{x: int}|null */
    }

    /** @param Collection<int, 'a'|'b'|null> $items */
    public function nullableLiteralsStayNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = 'a'|'b'|null */
    }

    /** @param Collection<int, class-string|null> $items */
    public function nullableClassStringStaysNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = class-string|null */
    }

    /** @param Collection<int, string|null>|EloquentCollection<int, Model> $items */
    public function receiverUnionKeepsNullAfterIsEmptyEarlyReturn(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Model|null|string */
    }

    /** @param EloquentCollection<int, Model>|Collection<int, string|null> $items */
    public function reversedReceiverUnionKeepsNullAfterIsEmptyEarlyReturn(Collection|EloquentCollection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
        /** @psalm-check-type-exact $_first = Model|null|string */
    }

    /** @param Collection<int, string>|Collection<int, int> $items */
    public function receiverUnionAfterIsNotEmpty(Collection $items): void
    {
        if ($items->isNotEmpty()) {
            $_count = $items->count();
            /** @psalm-check-type-exact $_count = int<1, max> */

            $_first = $items->first();
            /** @psalm-check-type-exact $_first = int|string */

            $_last = $items->last();
            /** @psalm-check-type-exact $_last = int|string */
        }
    }

    /** @param Collection<int, string|null>|EloquentCollection<int, Model> $items */
    public function receiverUnionKeepsNullAfterIsNotEmpty(Collection|EloquentCollection $items): void
    {
        if ($items->isNotEmpty()) {
            $_first = $items->first();
            /** @psalm-check-type-exact $_first = Model|null|string */
        }
    }

    /** @param Collection<int, class-string<Model>> $models */
    public function reportedShapeClassStringStaticCall(Collection $models): void
    {
        if ($models->isEmpty()) {
            return;
        }

        $model = $models->first();
        /** @psalm-check-type-exact $model = class-string<Model> */

        $model::query();
    }
}
?>
--EXPECTF--
