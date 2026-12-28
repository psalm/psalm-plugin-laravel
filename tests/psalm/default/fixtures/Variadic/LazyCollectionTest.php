<?php declare(strict_types=1);

namespace App;

use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/**
 * LazyCollection::has(), hasAny(), doesntContain(), doesntContainStrict(), zip()
 * mirror their Collection counterparts and accept variadic arguments via
 * func_get_args(). Without @psalm-variadic the multi-arg calls would be
 * rejected as TooManyArguments.
 *
 * @param LazyCollection<string, string> $c
 */
function lazy_collection_has_variadic(LazyCollection $c): void
{
    $_single = $c->has('name');

    $_variadic = $c->has('name', 'email', 'missing');
    assertType('bool', $_single);

    $_array = $c->has(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}

/** @param LazyCollection<string, string> $c */
function lazy_collection_has_any_variadic(LazyCollection $c): void
{
    $_single = $c->hasAny('name');

    $_variadic = $c->hasAny('name', 'email', 'missing');
    assertType('bool', $_single);

    $_array = $c->hasAny(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}

/** @param LazyCollection<int, string> $c */
function lazy_collection_doesnt_contain_variadic(LazyCollection $c): void
{
    $_single = $c->doesntContain('needle');

    $_triple = $c->doesntContain('status', '=', 'active');
    assertType('bool', $_single);
    assertType('bool', $_triple);
}

/** @param LazyCollection<int, string> $c */
function lazy_collection_doesnt_contain_strict_variadic(LazyCollection $c): void
{
    $_single = $c->doesntContainStrict('needle');

    $_triple = $c->doesntContainStrict('status', '=', 'active');
    assertType('bool', $_single);
    assertType('bool', $_triple);
}

/**
 * @param LazyCollection<int, string> $c
 * @param LazyCollection<int, string> $other
 */
function lazy_collection_zip_variadic(LazyCollection $c, LazyCollection $other): void
{
    $_one = $c->zip($other);

    $_two = $c->zip($other, ['x', 'y']);
    assertType('LazyCollection<int, LazyCollection<int, null|string>>', $_one);

    $_three = $c->zip($other, ['x', 'y'], ['a', 'b']);
    assertType('LazyCollection<int, LazyCollection<int, null|string>>', $_two);
    assertType('LazyCollection<int, LazyCollection<int, null|string>>', $_three);
}
?>
