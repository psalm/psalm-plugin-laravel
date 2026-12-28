<?php declare(strict_types=1);

namespace App;

use Illuminate\Support\MessageBag;
use function Psalm\Testing\assertType;

/**
 * MessageBag::has(), hasAny(), missing() accept variadic string keys via
 * func_get_args(). Without @psalm-variadic the multi-arg calls would be
 * rejected as TooManyArguments.
 */
function message_bag_has_variadic(MessageBag $bag): void
{
    $_single = $bag->has('name');

    $_variadic = $bag->has('name', 'email', 'missing');
    assertType('bool', $_single);

    $_array = $bag->has(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}

function message_bag_has_any_variadic(MessageBag $bag): void
{
    $_single = $bag->hasAny('name');

    $_variadic = $bag->hasAny('name', 'email');
    assertType('bool', $_single);

    $_array = $bag->hasAny(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}

function message_bag_missing_variadic(MessageBag $bag): void
{
    $_single = $bag->missing('name');

    $_variadic = $bag->missing('name', 'email', 'missing');
    assertType('bool', $_single);

    $_array = $bag->missing(['name', 'email']);
    assertType('bool', $_variadic);
    assertType('bool', $_array);
}
?>
