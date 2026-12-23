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
 * `isEmpty()` narrows `first()` (null when empty, non-null `TValue` otherwise); `isNotEmpty()` narrows only `count()`.
 *
 * The stub keeps exactly one if-true and one if-false assertion on `isEmpty()`, both on `first()`:
 * vimeo/psalm#9994 drops the if-false assertions of a method with several method-call assertions,
 * and a missing if-true half lets Laravel's `@phpstan-assert-if-true null $this->last()` merge in.
 * The if-false type is `(TValue is null ? mixed : TValue)`: Psalm also applies the negated if-true `null` to the
 * else branch, so a plain `TValue` would turn `int|null` into `int`. `isNotEmpty()` asserts nothing on
 * `first()`/`last()`: a `TValue` assertion is not common to the alternatives of a receiver union, so `first()`
 * would turn into `mixed` (see the known-limitation phpt). A nullable `TValue` therefore stays nullable (sound, not narrowed).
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
                                                                \Psalm\Testing\assertType('IsNotEmptyBadge', $first);

        return $first->type;
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstInsideIsEmptyBranch(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            $_first = $badges->first();
                                                          \Psalm\Testing\assertType('null', $_first);
        }
    }

    /** @param Collection<int, class-string<IsNotEmptyBadge>> $classes */
    public function classStringIsNullInsideIsEmptyBranch(Collection $classes): void
    {
        if ($classes->isEmpty()) {
            $_first = $classes->first();
                                                          \Psalm\Testing\assertType('null', $_first);
        }
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function unionValueAfterIsEmptyEarlyReturn(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
                                                                                      \Psalm\Testing\assertType('IsNotEmptyBadge|IsNotEmptyOtherBadge', $_first);
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge|null> $badges */
    public function nullableUnionValueAfterIsEmptyEarlyReturn(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
                                                                                           \Psalm\Testing\assertType('IsNotEmptyBadge|IsNotEmptyOtherBadge|null', $_first);
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function countAfterIsNotEmpty(Collection $badges): int
    {
        if ($badges->isNotEmpty()) {
            $count = $badges->count();
                                                                \Psalm\Testing\assertType('int<1, max>', $count);

            return $count;
        }

        return 0;
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstLastStayNullableAfterIsNotEmpty(Collection $badges): int
    {
        if ($badges->isNotEmpty()) {
            $first = $badges->first();
                                                                        

            $last = $badges->last(); \Psalm\Testing\assertType('IsNotEmptyBadge|null', $first);
                                                                        \Psalm\Testing\assertType('IsNotEmptyBadge|null', $last);

            return $first->type ?? $last->type ?? 0;
        }

        return 0;
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function unionValueKeepsFullUnionAfterIsNotEmpty(Collection $badges): void
    {
        if ($badges->isNotEmpty()) {
            $_first = $badges->first();
                                                                                               \Psalm\Testing\assertType('IsNotEmptyBadge|IsNotEmptyOtherBadge|null', $_first);
        }
    }

    /** @param Collection<int, IsNotEmptyBadge> $badges */
    public function firstOrNullAfterIsNotEmpty(Collection $badges): ?IsNotEmptyBadge
    {
        return $badges->isNotEmpty() ? $badges->first() : null;
    }

    /** @param Collection<int, IsNotEmptyBadge|IsNotEmptyOtherBadge> $badges */
    public function firstAfterNegatedIsNotEmptyEarlyReturn(Collection $badges): void
    {
        if (! $badges->isNotEmpty()) {
            return;
        }

        $_first = $badges->first();
                                                                                           \Psalm\Testing\assertType('IsNotEmptyBadge|IsNotEmptyOtherBadge|null', $_first);
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollectionReceiver(EloquentCollection $customers): void
    {
        if ($customers->isEmpty()) {
            return;
        }

        $_first = $customers->first();
                                                          \Psalm\Testing\assertType('Customer', $_first);
    }

    /** @param Collection<int, IsNotEmptyBadge|null> $badges */
    public function nullableValueStaysNullable(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            return;
        }

        $_first = $badges->first();
                                                                      \Psalm\Testing\assertType('IsNotEmptyBadge|null', $_first);
    }

    /** @param Collection<int, int|null> $numbers */
    public function nullableIntStaysNullable(Collection $numbers): void
    {
        if ($numbers->isEmpty()) {
            return;
        }

        $_first = $numbers->first();
                                                          \Psalm\Testing\assertType('int|null', $_first);
    }

    /** @param Collection<int, int|string|null> $values */
    public function nullableScalarUnionStaysNullable(Collection $values): void
    {
        if ($values->isEmpty()) {
            return;
        }

        $_first = $values->first();
                                                                 \Psalm\Testing\assertType('int|string|null', $_first);
    }

    /** @param Collection<int, int|string> $values */
    public function nonNullScalarUnionIsKeptWhole(Collection $values): void
    {
        if ($values->isEmpty()) {
            return;
        }

        $_first = $values->first();
                                                            \Psalm\Testing\assertType('int|string', $_first);
    }

    /** @param Collection<int, IsNotEmptyBadge|null> $badges */
    public function nullableValueIsNullInsideIsEmptyBranch(Collection $badges): void
    {
        if ($badges->isEmpty()) {
            $_first = $badges->first();
                                                          \Psalm\Testing\assertType('null', $_first);
        }
    }

    /** @param Collection<int, array{x: int}|null> $items */
    public function nullableShapeStaysNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
                                                                    \Psalm\Testing\assertType('array{x: int}|null', $_first);
    }

    /** @param Collection<int, 'a'|'b'|null> $items */
    public function nullableLiteralsStayNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
                                                              \Psalm\Testing\assertType('\'a\'|\'b\'|null', $_first);
    }

    /** @param Collection<int, class-string|null> $items */
    public function nullableClassStringStaysNullable(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $_first = $items->first();
                                                                   \Psalm\Testing\assertType('class-string|null', $_first);
    }

    /** @param Collection<int, class-string<Model>> $models */
    public function reportedShapeClassStringStaticCall(Collection $models): void
    {
        if ($models->isEmpty()) {
            return;
        }

        $model = $models->first();
                                                                   

        $model::query(); \Psalm\Testing\assertType('class-string<Model>', $model);
    }
}
?>
