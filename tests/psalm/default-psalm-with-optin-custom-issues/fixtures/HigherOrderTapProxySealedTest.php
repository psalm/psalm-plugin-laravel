<?php declare(strict_types=1);

use Illuminate\Support\HigherOrderTapProxy;
use Illuminate\Support\Stringable;

/**
 * Under sealAllMethods, a proxied call must resolve through HigherOrderTapProxy::__call rather
 * than raise UndefinedMagicMethod — the generic stub carries `__call`, so no proxy handler is
 * needed even in sealed mode.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1110
 */
function tap_proxy_sealed_chain(): void
{
    $_proxy = (new Stringable('x'))->tap();
                                                                            

    $_target = (new Stringable('x'))->tap()->upper(); \Psalm\Testing\assertType('HigherOrderTapProxy<Stringable>', $_proxy);
                                                         \Psalm\Testing\assertType('Stringable', $_target);
}
?>
