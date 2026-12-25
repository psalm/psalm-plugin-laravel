--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('14.0.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/**
 * `Arrayable<TKey, TValue>` inputs before Laravel 14, which changes the template to `Arrayable<TReturn of array>`:
 * ArrayableReturnTemplateTest.phpt.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/808
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1892
 */

// the exact regression repro - must-pass base-parity case.
/**
 * @template T
 * @param Arrayable<int, T> $x
 * @return Collection<int, T>
 */
function collectArrayableParam(Arrayable $x): Collection {
    return collect($x);
}

// user interface extending Arrayable - not enum-shaped, so resolve() defers; Psalm's
// own argument-type checking resolves MyArrayableDto's Arrayable subtyping against the stub.
/** @extends Arrayable<int, string> */
interface MyArrayableDto extends Arrayable
{
}

function collectUserInterfaceParam(MyArrayableDto $x): Collection {
    $result = collect($x);
    /** @psalm-check-type-exact $result = Collection<int, string> */
    return $result;
}

// interface-typed argument through Collection::make() too, not just collect().
/**
 * @template T
 * @param Arrayable<int, T> $x
 * @return Collection<int, T>
 */
function makeArrayableParam(Arrayable $x): Collection {
    return Collection::make($x);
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
--EXPECTF--
