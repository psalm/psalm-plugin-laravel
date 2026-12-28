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
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param Collection<string, int> $other
 */
function diff_intersect(Collection $c, LazyCollection $l, Enumerable $e, Collection $other): void
{
    $_cd = $c->diff($other);
    assertType('Collection<int, string>', $_cd);
    $_cd2 = $c->diff([1, 2]);
    assertType('Collection<int, string>', $_cd2);
    $_ci = $c->intersect($other);
    assertType('Collection<int, string>', $_ci);
    $_ld = $l->diff($other);
    assertType('LazyCollection<int, string>', $_ld);
    $_li = $l->intersect([1]);
    assertType('LazyCollection<int, string>', $_li);
    $_ed = $e->diff($other);
    assertType('Enumerable<int, string>', $_ed);
    $_ei = $e->intersect([1]);
    assertType('Enumerable<int, string>', $_ei);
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
    assertType('Collection<int|string, int|string>', $_cu);
    $_cr = $c->replace(['a' => 1]);
    assertType('Collection<\'a\'|int, 1|string>', $_cr);
    $_lu = $l->union($other);
    assertType('LazyCollection<int|string, int|string>', $_lu);
    $_lr = $l->replace(['a' => 1]);
    assertType('LazyCollection<\'a\'|int, 1|string>', $_lr);
    $_eu = $e->union($other);
    assertType('Enumerable<int|string, int|string>', $_eu);
    $_er = $e->replace(['a' => 1]);
    assertType('Enumerable<\'a\'|int, 1|string>', $_er);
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
    assertType('string|null', $_u);
    $_r = $bag->replace(['abc'])->first();
    assertType('string|null', $_r);
    $_wide = $bag->union(['k' => 1]);
    assertType('Collection<\'k\'|int, 1|string>', $_wide);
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
    assertType('Collection<int, string>', $_cu);
    $_lr = $l->replace(['x']);
    assertType('LazyCollection<int, string>', $_lr);
    $_eu = $customers->union($more)->load('vehicles');
    assertType('EloquentCollection<int, Customer>', $_eu);
    $_er = $customers->replace($more);
    assertType('EloquentCollection<int, Customer>', $_er);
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
    assertType('Collection<string, int|string>', $_r);

    return $c->union($items);
}

/**
 * @param LazyCollection<string, string> $l
 * @param array<string, int|string> $items
 */
function partly_fitting_lazy_input_widens_whole(LazyCollection $l, array $items): void
{
    $_u = $l->union($items);
    assertType('LazyCollection<string, int|string>|LazyCollection<string, string>', $_u);
}

/**
 * array_diff()/array_intersect() compare string representations, so a value without one throws.
 * A marker holds one part of the message, and its middle differs on Laravel 14: hence two calls each.
 *
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 */
function non_stringable_values_are_rejected(Collection $c, LazyCollection $l, Enumerable $e): void
{
    $c->diff([new \stdClass()]); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::diff expects Illuminate\Contracts\Support\Arrayable<"
    $c->diff([new \stdClass()]); // error: InvalidArgument ", but list{stdClass} provided"
    $c->intersect([new \stdClass()]); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::intersect expects Illuminate\Contracts\Support\Arrayable<"
    $c->intersect([new \stdClass()]); // error: InvalidArgument ", but list{stdClass} provided"
    $l->diff([new \stdClass()]); // error: InvalidArgument "Argument 1 of Illuminate\Support\LazyCollection::diff expects Illuminate\Contracts\Support\Arrayable<"
    $l->diff([new \stdClass()]); // error: InvalidArgument ", but list{stdClass} provided"
    $e->intersect([new \stdClass()]); // error: InvalidArgument "Argument 1 of Illuminate\Support\Enumerable::intersect expects Illuminate\Contracts\Support\Arrayable<"
    $e->intersect([new \stdClass()]); // error: InvalidArgument ", but list{stdClass} provided"
}
