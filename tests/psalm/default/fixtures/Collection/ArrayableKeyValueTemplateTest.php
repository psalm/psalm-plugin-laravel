<?php
// psalm-tester: requires laravel/framework <14.0.0
declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/**
 * `Arrayable<TKey, TValue>` inputs before Laravel 14, which changes the template to `Arrayable<TReturn of array>`:
 * ArrayableReturnTemplateTest.php.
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
    assertType('Collection<int, string>', $result);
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
    $_cd = $c->diff($wideKeys);
    assertType('Collection<int, string>', $_ci);
    $_li = $l->intersect($list);
    assertType('Collection<int, string>', $_cd);
    $_ld = $l->diff($wideKeys);
    assertType('LazyCollection<int, string>', $_li);
    $_ei = $e->intersect($list);
    assertType('LazyCollection<int, string>', $_ld);
    $_ed = $e->diff($wideKeys);
    assertType('Enumerable<int, string>', $_ei);
    assertType('Enumerable<int, string>', $_ed);
}
