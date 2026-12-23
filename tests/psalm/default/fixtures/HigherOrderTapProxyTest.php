<?php declare(strict_types=1);

use Illuminate\Http\Client\Response;
use Illuminate\Support\HigherOrderTapProxy;
use Illuminate\Support\Stringable;
use function Psalm\Testing\assertType;

/**
 * The no-arg higher-order form of Tappable::tap() — typed by the Tappable stub's conditional
 * return as a generic HigherOrderTapProxy over the target, with `__call` threading the target type back.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1110
 */

/** No-arg tap() yields the proxy, generic over the target. */
function tap_proxy_noarg(): void
{
    $_r = (new Stringable('x'))->tap();
    assertType('HigherOrderTapProxy<Stringable>', $_r);
}

/** A proxied call returns the TARGET, not the called method's own return — and never errors. */
function tap_proxy_chained_returns_target(): void
{
    $_fluent = (new Stringable('x'))->tap()->upper();

    // isEmpty() normally returns bool; through the proxy it returns the target instead.
    $_nonFluent = (new Stringable('x'))->tap()->isEmpty();
    assertType('Stringable', $_fluent);
    assertType('Stringable', $_nonFluent);
}

/** The proxy exposes the target via $target. */
function tap_proxy_target_property(): void
{
    $_r = (new Stringable('x'))->tap()->target;
    assertType('Stringable', $_r);
}

/** tap() with a callback still returns the instance — no proxy. */
function tap_proxy_with_callback(): void
{
    $_r = (new Stringable('x'))->tap(static function (Stringable $s): void {
        echo (string) $s;
    });
    assertType('Stringable', $_r);
}

/** Works for any direct Tappable user, e.g. Http\Client\Response. */
function tap_proxy_on_response(Response $response): void
{
    $_proxy = $response->tap();

    $_target = $response->tap()->status();
    assertType('HigherOrderTapProxy<Response>', $_proxy);
    assertType('Response', $_target);
}

/** A nullable callable could be either branch at runtime → union of proxy and instance. */
function tap_proxy_nullable_callback(?callable $cb): void
{
    $_r = (new Stringable('x'))->tap($cb);
    assertType('HigherOrderTapProxy<Stringable>|Stringable', $_r);
}

/** An explicit literal `null` is the same as the no-arg form — the proxy, not the instance. */
function tap_proxy_explicit_null(): void
{
    $_r = (new Stringable('x'))->tap(null);
    assertType('HigherOrderTapProxy<Stringable>', $_r);
}

/**
 * `$this` as the receiver (the one call site that carries a literal `static`): the proxy's
 * template arg keeps `static`, and a chained call still resolves to the target rather than
 * re-binding to the proxy as a `TapHost&HigherOrderTapProxy<...>` intersection.
 */
class TapHost
{
    use \Illuminate\Support\Traits\Tappable;

    public function name(): string
    {
        return 'x';
    }

    public function probe(): void
    {
        $_self = $this->tap();

        $_target = $this->tap()->name();
        assertType('HigherOrderTapProxy<TapHost&static>', $_self);
        assertType('TapHost&static', $_target);
    }
}

/**
 * Callback shapes that must NOT select the proxy branch: typed / parameterless / static closures,
 * arrow fns and first-class callables all return the instance.
 */
function tap_proxy_callback_shapes_return_instance(): void
{
    $s = new Stringable('x');

    $_typed = $s->tap(static fn (Stringable $x): string => (string) $x);

    $_noParams = $s->tap(static function (): void {});
    assertType('Stringable', $_typed);

    $_firstClass = $s->tap(strlen(...));
    assertType('Stringable', $_noParams);
    assertType('Stringable', $_firstClass);
}
?>
