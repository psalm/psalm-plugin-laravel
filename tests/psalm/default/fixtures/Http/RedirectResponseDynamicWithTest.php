<?php declare(strict_types=1);

namespace App\Sandbox\RedirectResponseDynamicWith;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use function Psalm\Testing\assertType;

// `RedirectResponse::__call()` serves `with{Key}($value)` as `with('key', $value)` and returns `$this`.

abstract class Sub extends RedirectResponse
{
    public function viaThis(): static
    {
        $_ = $this->withInside(1);
        assertType('Sub&static', $_);
        return $_;
    }
}

interface Marker {}

function helper_chain(): RedirectResponse
{
    $_ = redirect()->back()->withSuccess(true);
    assertType('RedirectResponse', $_);
    return $_;
}

function declared_and_dynamic_chain(RedirectResponse $r): RedirectResponse
{
    $_ = $r->withErrors(['a' => 'b'])->withSuccess(true)->withInput(['a' => 1]);
    assertType('RedirectResponse', $_);
    return $_;
}

/** Laravel's prefix test is on the spelled name; the rest of the name is free. */
function lowercase_name(RedirectResponse $r): RedirectResponse
{
    $_ = $r->withsuccess(true);
    assertType('RedirectResponse', $_);
    return $_;
}

function subclass(Sub $s): Sub
{
    $_ = $s->withFoo(1);
    assertType('Sub', $_);
    return $_;
}

function nullsafe(?RedirectResponse $r): ?RedirectResponse
{
    $_ = $r?->withFoo(1);
    assertType('RedirectResponse|null', $_);
    return $_;
}

function union(RedirectResponse|View $r): RedirectResponse|View
{
    $_ = $r->withFoo(1);
    assertType('RedirectResponse|View', $_);
    return $_;
}

/**
 * @param RedirectResponse&Marker $r
 * @return RedirectResponse&Marker
 */
function intersection(RedirectResponse $r): RedirectResponse
{
    $_ = $r->withFoo(1);
    assertType('RedirectResponse&Marker', $_);
    return $_;
}

/**
 * Psalm dispatches to the `RedirectResponse` part although `Marker` heads the intersection.
 *
 * @param Marker&RedirectResponse $r
 * @return Marker&RedirectResponse
 */
function intersection_headed_by_another_type(RedirectResponse $r): RedirectResponse
{
    $_ = $r->withFoo(1);
    assertType('Marker&RedirectResponse', $_);
    return $_;
}

/**
 * An object-shape part has no class storage; it does not own the name unless it declares the method.
 *
 * @param RedirectResponse&object{ticket: int} $r
 * @return RedirectResponse&object{ticket: int}
 */
function intersection_with_an_object_shape(RedirectResponse $r): RedirectResponse
{
    $_ = $r->withSuccess(true);
    assertType('RedirectResponse&object{ticket: int}', $_);
    return $_;
}

/**
 * @template T of RedirectResponse
 * @param T $r
 * @return T
 */
function template(RedirectResponse $r): RedirectResponse
{
    return $r->withFoo(1);
}

/** @param list<mixed> $args */
function unpack(RedirectResponse $r, array $args): RedirectResponse
{
    $_ = $r->withFoo(...$args);
    assertType('RedirectResponse', $_);
    return $_;
}

/** Boot macros (tests/Type/macro-fixtures.php) win over `__call`, a `with*`-named one included. */
function macro_first(RedirectResponse $r, Sub $s): int
{
    $_ = $r->withFixtureMacro('x');
    assertType('int', $_);
    return $_ + $s->withFixtureMacro('x') + $r->fixtureRedirectMacro('x');
}
?>
