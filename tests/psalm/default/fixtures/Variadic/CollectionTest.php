<?php declare(strict_types=1);

namespace App;

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

/**
 * Collection::has(), doesntContain(), doesntContainStrict(), zip() accept variadic
 * arguments via func_get_args(). Without @psalm-variadic the multi-arg calls would
 * be rejected as TooManyArguments.
 *
 * @param Collection<string, string> $c
 */
function collection_has_variadic(Collection $c): void
{
    $_single = $c->has('name');

    $_variadic = $c->has('name', 'email', 'missing');
    assertType('bool', $_single);

    $_array = $c->has(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}

/** @param Collection<int, string> $c */
function collection_doesnt_contain_variadic(Collection $c): void
{
    $_single = $c->doesntContain('needle');

    $_triple = $c->doesntContain('status', '=', 'active');
    assertType('bool', $_single);
    assertType('bool', $_triple);
}

/** @param Collection<int, string> $c */
function collection_doesnt_contain_strict_variadic(Collection $c): void
{
    $_single = $c->doesntContainStrict('needle');

    $_triple = $c->doesntContainStrict('status', '=', 'active');
    assertType('bool', $_single);
    assertType('bool', $_triple);
}

/**
 * @param Collection<int, string> $c
 * @param Collection<int, string> $other
 */
function collection_zip_variadic(Collection $c, Collection $other): void
{
    $_one = $c->zip($other);

    $_two = $c->zip($other, ['x', 'y']);
    assertType('Collection<int, Collection<int, null|string>>', $_one);

    $_three = $c->zip($other, ['x', 'y'], ['a', 'b']);
    assertType('Collection<int, Collection<int, null|string>>', $_two);
    assertType('Collection<int, Collection<int, null|string>>', $_three);
}
?>
