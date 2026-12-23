<?php declare(strict_types=1);

namespace App\Sandbox\FluentDynamicCall;

use Illuminate\Support\Fluent;
use function Psalm\Testing\assertType;

// `Fluent::__call()` stores any undeclared name as an attribute and returns `$this` (stubs/common/Support/Fluent.phpstub).

/**
 * @method string declaredByTag()
 * @extends Fluent<string, mixed>
 */
final class Tagged extends Fluent {}

interface Marker {}

/**
 * @param Fluent<string, int> $f
 * @return Fluent<string, int>
 */
function keeps_generics(Fluent $f): Fluent
{
    $_ = $f->anything(5);
    assertType('Fluent<string, int>', $_);
    return $_;
}

/**
 * No argument stores `true`, `null` is a `?TValue`; arguments after the first, named ones included, are ignored.
 *
 * @param Fluent<string, int> $f
 * @return Fluent<string, int>
 */
function argument_counts(Fluent $f): Fluent
{
    $_ = $f->flag()->one(1)->nothing(null)->extra(1, 2)->named(value: 1);
    assertType('Fluent<string, int>', $_);
    return $_;
}

/** An inferred literal instance widens like `set()`, so a later `get()` of the new key is accepted. The variable still prints as created. */
function widens_like_set(): mixed
{
    $f = (new Fluent(['a' => 1]))->b('x');
    assertType('Fluent<\'a\', 1>', $f);
    $_ = $f->get('b');
    assertType('\'x\'|1|null', $_);
    return $_;
}

function bare(Fluent $f): Fluent
{
    $_ = $f->anything('x');
    assertType('Fluent<array-key, mixed>', $_);
    return $_;
}

/**
 * @param Fluent<string, int>|null $f
 * @return Fluent<string, int>|null
 */
function nullsafe(?Fluent $f): ?Fluent
{
    $_ = $f?->anything(1);
    assertType('Fluent<string, int>|null', $_);
    return $_;
}

/**
 * @param Fluent<string, int>&Marker $f
 * @return Fluent<string, int>&Marker
 */
function intersection(Fluent $f): Fluent
{
    $_ = $f->anything(1);
    assertType('Fluent<string, int>&Marker', $_);
    return $_;
}

/**
 * @template T of Fluent<string, int>
 * @param T $f
 * @return T
 */
function template(Fluent $f): Fluent
{
    return $f->anything(1);
}

/**
 * @param Fluent<string, int> $f
 * @return Fluent<string, int>
 */
function first_class_callable(Fluent $f): Fluent
{
    $callable = $f->anything(...);
    $_ = $callable(5);
    assertType('Fluent<string, int>', $_);
    return $_;
}

function tag_keeps_its_type(Tagged $t): string
{
    $_ = $t->declaredByTag();
    assertType('string', $_);
    return $_;
}

/**
 * The re-declared class is not sealed for magic properties either: Laravel's `__get()` reads any attribute.
 *
 * @param Fluent<string, int> $f
 */
function magic_property(Fluent $f, \Illuminate\Http\Request $request): mixed
{
    $_ = $f->name;
    assertType('int|null', $_);
    return $request->fluent()->name ?? $_;
}

/** A boot macro (tests/Type/macro-fixtures.php) wins over `__call`, on the class and on a subclass. */
function macro_first(Fluent $f, Tagged $t): int
{
    $_ = $f->fixtureFluentMacro('x');
    assertType('int', $_);
    return $_ + $t->fixtureFluentMacro('x');
}
?>
