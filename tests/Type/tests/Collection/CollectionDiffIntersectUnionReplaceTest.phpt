--FILE--
<?php declare(strict_types=1);

/**
 * diff()/intersect() only compare their input and return a subset of the receiver, so the input is
 * not bound to TKey/TValue, only to string-convertible values. union()/replace() store the input's
 * entries: the result stays static while the input fits TKey/TValue and otherwise widens to the
 * union of both sides' key and value types instead of rejecting a foreign input.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1892
 */

use App\Models\Customer;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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
    /** @psalm-check-type-exact $_cd = Collection<int, string> */
    $_cd2 = $c->diff([1, 2]);
    /** @psalm-check-type-exact $_cd2 = Collection<int, string> */
    $_ci = $c->intersect($other);
    /** @psalm-check-type-exact $_ci = Collection<int, string> */
    $_ld = $l->diff($other);
    /** @psalm-check-type-exact $_ld = LazyCollection<int, string> */
    $_li = $l->intersect([1]);
    /** @psalm-check-type-exact $_li = LazyCollection<int, string> */
    $_ed = $e->diff($other);
    /** @psalm-check-type-exact $_ed = Enumerable<int, string> */
    $_ei = $e->intersect([1]);
    /** @psalm-check-type-exact $_ei = Enumerable<int, string> */
}

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param Collection<string, int> $other
 */
function union_replace(Collection $c, LazyCollection $l, Enumerable $e, Collection $other): void
{
    $_cu = $c->union($other);
    /** @psalm-check-type-exact $_cu = Collection<int|string, int|string> */
    $_cr = $c->replace(['a' => 1]);
    /** @psalm-check-type-exact $_cr = Collection<'a'|int, 1|string> */
    $_lu = $l->union($other);
    /** @psalm-check-type-exact $_lu = LazyCollection<int|string, int|string> */
    $_lr = $l->replace(['a' => 1]);
    /** @psalm-check-type-exact $_lr = LazyCollection<'a'|int, 1|string> */
    $_eu = $e->union($other);
    /** @psalm-check-type-exact $_eu = Enumerable<int|string, int|string> */
    $_er = $e->replace(['a' => 1]);
    /** @psalm-check-type-exact $_er = Enumerable<'a'|int, 1|string> */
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
    /** @psalm-check-type-exact $_ci = Collection<int, string> */
    $_cd = $c->diff($wideKeys);
    /** @psalm-check-type-exact $_cd = Collection<int, string> */
    $_li = $l->intersect($list);
    /** @psalm-check-type-exact $_li = LazyCollection<int, string> */
    $_ld = $l->diff($wideKeys);
    /** @psalm-check-type-exact $_ld = LazyCollection<int, string> */
    $_ei = $e->intersect($list);
    /** @psalm-check-type-exact $_ei = Enumerable<int, string> */
    $_ed = $e->diff($wideKeys);
    /** @psalm-check-type-exact $_ed = Enumerable<int, string> */
}

/**
 * @template T
 *
 * @extends Collection<int, T>
 */
final class Bag extends Collection {}

/**
 * A subclass with its own template list keeps its type when the input fits the receiver.
 *
 * @param Bag<string> $bag
 */
function subclass_keeps_its_templates(Bag $bag): void
{
    $_u = $bag->union(['abc'])->first();
    /** @psalm-check-type-exact $_u = string|null */
    $_r = $bag->replace(['abc'])->first();
    /** @psalm-check-type-exact $_r = string|null */
    $_wide = $bag->union(['k' => 1]);
    /** @psalm-check-type-exact $_wide = Collection<'k'|int, 1|string> */
}

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param EloquentCollection<int, Customer> $customers
 * @param EloquentCollection<int, Customer> $more
 */
function fitting_input_keeps_static(Collection $c, LazyCollection $l, EloquentCollection $customers, EloquentCollection $more): void
{
    $_cu = $c->union([5 => 'x']);
    /** @psalm-check-type-exact $_cu = Collection<int, string> */
    $_lr = $l->replace(['x']);
    /** @psalm-check-type-exact $_lr = LazyCollection<int, string> */
    $_eu = $customers->union($more)->load('vehicles');
    /** @psalm-check-type-exact $_eu = EloquentCollection<int, Customer> */
    $_er = $customers->replace($more);
    /** @psalm-check-type-exact $_er = EloquentCollection<int, Customer> */
}

/**
 * An input only partly of TValue widens as a whole, not into `static|Collection<…>`, which an
 * invariant declared return would reject.
 *
 * @param Collection<string, string> $c
 * @param array<string, int|string> $items
 * @return Collection<string, int|string>
 */
function partly_fitting_input_widens_whole(Collection $c, array $items): Collection
{
    $_r = $c->replace($items);
    /** @psalm-check-type-exact $_r = Collection<string, int|string> */

    return $c->union($items);
}

/**
 * @param LazyCollection<string, string> $l
 * @param array<string, int|string> $items
 */
function partly_fitting_lazy_input_widens_whole(LazyCollection $l, array $items): void
{
    $_u = $l->union($items);
    /** @psalm-check-type-exact $_u = LazyCollection<string, int|string> */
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
