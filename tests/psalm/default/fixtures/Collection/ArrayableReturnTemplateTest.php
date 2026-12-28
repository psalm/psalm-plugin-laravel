<?php
// psalm-tester: requires laravel/framework >=14.0.0
declare(strict_types=1);

namespace App\Sandbox\ArrayableReturnTemplate;

use App\Models\Customer;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Fluent;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/** Laravel 14 replaces `Arrayable<TKey, TValue>` with `Arrayable<TReturn of array>` (laravel/framework#60776). */

/** @extends Arrayable<array<int, string>> */
interface NamesDto extends Arrayable {}

/**
 * @template T
 * @param Arrayable<array<int, T>> $x
 * @return Collection<int, T>
 */
function collect_generic(Arrayable $x): Collection
{
    return collect($x);
}

/**
 * @template T
 * @param Arrayable<array<int, T>> $x
 * @return Collection<int, T>
 */
function make_generic(Arrayable $x): Collection
{
    return Collection::make($x);
}

/** @param Arrayable<array<int, string>> $x */
function factories(Arrayable $x, NamesDto $dto): void
{
    $_collect = collect($x);
    assertType('Collection<int, string>', $_collect);
    $_dto = collect($dto);
    assertType('Collection<int, string>', $_dto);
    $_lazy = LazyCollection::make($x);
    assertType('LazyCollection<int, string>', $_lazy);
}

/** @param Arrayable<array<int, string>> $_x */
function takes_names(Arrayable $_x): void {}

/** @param Arrayable<array<string, mixed>> $_x */
function takes_metadata(Arrayable $_x): void {}

/** @param Arrayable<array<string, int>> $_x */
function takes_attributes(Arrayable $_x): void {}

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param Paginator<int, string> $p
 * @param LengthAwarePaginator<int, string> $lap
 * @param CursorPaginator<int, string> $cp
 * @param Fluent<string, int> $f
 */
function implementations(Collection $c, LazyCollection $l, Enumerable $e, Paginator $p, LengthAwarePaginator $lap, CursorPaginator $cp, Fluent $f): void
{
    takes_names($c);
    takes_names($l);
    takes_names($e);
    takes_metadata($p);
    takes_metadata($lap);
    takes_metadata($cp);
    takes_attributes($f);
}

/**
 * @param Collection<int, string> $c
 * @param LazyCollection<int, string> $l
 * @param Enumerable<int, string> $e
 * @param EloquentCollection<int, Customer> $customers
 * @param Arrayable<array<string, int>> $x
 * @param Arrayable<array<int, string>> $names
 */
function inputs(Collection $c, LazyCollection $l, Enumerable $e, EloquentCollection $customers, Arrayable $x, Arrayable $names): void
{
    $_merge = $c->merge($x);
    assertType('Collection<int|string, int|string>', $_merge);
    $_combine = $c->combine($x);
    assertType('Collection<array-key, int>', $_combine);
    $_zip = $c->zip($x);
    assertType('Collection<int, Collection<int, int|string|null>>', $_zip);
    $_lazyZip = $l->zip($x);
    assertType('LazyCollection<int, LazyCollection<int, int|string|null>>', $_lazyZip);
    $_eloquentZip = $customers->zip($x);
    assertType('Collection<int, Collection<int, Customer|int|null>>', $_eloquentZip);

    $_diff = $c->diff($x);
    assertType('Collection<int, string>', $_diff);
    $_intersect = $c->intersect($names);
    assertType('Collection<int, string>', $_intersect);
    $_lazyDiff = $l->diff($x);
    assertType('LazyCollection<int, string>', $_lazyDiff);
    $_lazyIntersect = $l->intersect($names);
    assertType('LazyCollection<int, string>', $_lazyIntersect);
    $_enumerableDiff = $e->diff($x);
    assertType('Enumerable<int, string>', $_enumerableDiff);
    $_enumerableIntersect = $e->intersect($names);
    assertType('Enumerable<int, string>', $_enumerableIntersect);

    $_union = $c->union($x);
    assertType('Collection<int|string, int|string>', $_union);
    $_unionKept = $c->union($names);
    assertType('Collection<int, string>', $_unionKept);
    $_replace = $c->replace($x);
    assertType('Collection<int|string, int|string>', $_replace);
    $_lazyUnion = $l->union($x);
    assertType('LazyCollection<int|string, int|string>', $_lazyUnion);
    $_lazyReplace = $l->replace($x);
    assertType('LazyCollection<int|string, int|string>', $_lazyReplace);
    $_enumerableUnion = $e->union($x);
    assertType('Enumerable<int|string, int|string>', $_enumerableUnion);
    $_enumerableReplace = $e->replace($x);
    assertType('Enumerable<int|string, int|string>', $_enumerableReplace);
}
