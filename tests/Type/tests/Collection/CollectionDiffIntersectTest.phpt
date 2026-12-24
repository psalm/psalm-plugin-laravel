--FILE--
<?php declare(strict_types=1);

/**
 * diff()/intersect() only compare their input and return a subset of the receiver, so the input is
 * not bound to TKey/TValue, only to string-convertible values.
 *
 * union()/replace() keep Laravel's signature here: their 4.x stub picks `static` or a widened Collection with a
 * conditional on class templates, which Psalm 6 always resolves to `static`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1892
 */

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param Collection<string, int> $other
 */
function diff_intersect(Collection $c, LazyCollection $l, Enumerable $e, Collection $other): void
{
    $_cd = $c->diff($other);
    /** @psalm-check-type-exact $_cd = Collection<int, string>&static */
    $_cd2 = $c->diff([1, 2]);
    /** @psalm-check-type-exact $_cd2 = Collection<int, string>&static */
    $_ci = $c->intersect($other);
    /** @psalm-check-type-exact $_ci = Collection<int, string>&static */
    $_ld = $l->diff($other);
    /** @psalm-check-type-exact $_ld = LazyCollection<int, string>&static */
    $_li = $l->intersect([1]);
    /** @psalm-check-type-exact $_li = LazyCollection<int, string>&static */
    $_ed = $e->diff($other);
    /** @psalm-check-type-exact $_ed = Enumerable<int, string>&static */
    $_ei = $e->intersect([1]);
    /** @psalm-check-type-exact $_ei = Enumerable<int, string>&static */
}

/**
 * An Arrayable that is not iterable binds the comparison input on its own.
 *
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param Arrayable<int, string> $list
 * @param Arrayable<array-key, string> $wideKeys
 */
function non_iterable_arrayable(Collection $c, LazyCollection $l, Enumerable $e, Arrayable $list, Arrayable $wideKeys): void
{
    $_ci = $c->intersect($list);
    /** @psalm-check-type-exact $_ci = Collection<int, string>&static */
    $_cd = $c->diff($wideKeys);
    /** @psalm-check-type-exact $_cd = Collection<int, string>&static */
    $_li = $l->intersect($list);
    /** @psalm-check-type-exact $_li = LazyCollection<int, string>&static */
    $_ld = $l->diff($wideKeys);
    /** @psalm-check-type-exact $_ld = LazyCollection<int, string>&static */
    $_ei = $e->intersect($list);
    /** @psalm-check-type-exact $_ei = Enumerable<int, string>&static */
    $_ed = $e->diff($wideKeys);
    /** @psalm-check-type-exact $_ed = Enumerable<int, string>&static */
}

/**
 * array_diff()/array_intersect() compare string representations, so a value without one throws.
 *
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 */
function non_stringable_values_are_rejected(Collection $c, LazyCollection $l, Enumerable $e): void
{
    $c->diff([new \stdClass()]);
    $c->intersect([new \stdClass()]);
    $l->diff([new \stdClass()]);
    $e->intersect([new \stdClass()]);
}
--EXPECTF--
InvalidArgument on line %d: Argument 1 of Illuminate\Support\Collection::diff expects %s, but list{stdClass} provided
InvalidArgument on line %d: Argument 1 of Illuminate\Support\Collection::intersect expects %s, but list{stdClass} provided
InvalidArgument on line %d: Argument 1 of Illuminate\Support\LazyCollection::diff expects %s, but list{stdClass} provided
InvalidArgument on line %d: Argument 1 of Illuminate\Support\Enumerable::intersect expects %s, but list{stdClass} provided
