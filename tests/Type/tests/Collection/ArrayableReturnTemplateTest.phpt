--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('14.0.0');
--FILE--
<?php declare(strict_types=1);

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
    /** @psalm-check-type-exact $_collect = Collection<int, string> */
    $_dto = collect($dto);
    /** @psalm-check-type-exact $_dto = Collection<int, string> */
    $_lazy = LazyCollection::make($x);
    /** @psalm-check-type-exact $_lazy = LazyCollection<int, string> */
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
    /** @psalm-check-type-exact $_merge = Collection<int|string, int|string> */
    $_combine = $c->combine($x);
    /** @psalm-check-type-exact $_combine = Collection<array-key, int> */
    $_zip = $c->zip($x);
    /** @psalm-check-type-exact $_zip = Collection<int, Collection<int, int|string|null>> */
    $_lazyZip = $l->zip($x);
    /** @psalm-check-type-exact $_lazyZip = LazyCollection<int, LazyCollection<int, int|string|null>> */
    $_eloquentZip = $customers->zip($x);
    /** @psalm-check-type-exact $_eloquentZip = Collection<int, Collection<int, Customer|int|null>> */

    $_diff = $c->diff($x);
    /** @psalm-check-type-exact $_diff = Collection<int, string> */
    $_intersect = $c->intersect($names);
    /** @psalm-check-type-exact $_intersect = Collection<int, string> */
    $_lazyDiff = $l->diff($x);
    /** @psalm-check-type-exact $_lazyDiff = LazyCollection<int, string> */
    $_lazyIntersect = $l->intersect($names);
    /** @psalm-check-type-exact $_lazyIntersect = LazyCollection<int, string> */
    $_enumerableDiff = $e->diff($x);
    /** @psalm-check-type-exact $_enumerableDiff = Enumerable<int, string> */
    $_enumerableIntersect = $e->intersect($names);
    /** @psalm-check-type-exact $_enumerableIntersect = Enumerable<int, string> */

    $_union = $c->union($x);
    /** @psalm-check-type-exact $_union = Collection<int|string, int|string> */
    $_unionKept = $c->union($names);
    /** @psalm-check-type-exact $_unionKept = Collection<int, string> */
    $_replace = $c->replace($x);
    /** @psalm-check-type-exact $_replace = Collection<int|string, int|string> */
    $_lazyUnion = $l->union($x);
    /** @psalm-check-type-exact $_lazyUnion = LazyCollection<int|string, int|string> */
    $_lazyReplace = $l->replace($x);
    /** @psalm-check-type-exact $_lazyReplace = LazyCollection<int|string, int|string> */
    $_enumerableUnion = $e->union($x);
    /** @psalm-check-type-exact $_enumerableUnion = Enumerable<int|string, int|string> */
    $_enumerableReplace = $e->replace($x);
    /** @psalm-check-type-exact $_enumerableReplace = Enumerable<int|string, int|string> */
}
--EXPECTF--
