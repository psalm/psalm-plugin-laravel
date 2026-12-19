--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\FluentDynamicCall;

use Illuminate\Support\Fluent;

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
    /** @psalm-check-type-exact $_ = Fluent<string, int> */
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
    /** @psalm-check-type-exact $_ = Fluent<string, int> */
    return $_;
}

/** An inferred literal instance widens like `set()`, so a later `get()` of the new key is accepted. */
function widens_like_set(): mixed
{
    $f = (new Fluent(['a' => 1]))->b('x');
    /** @psalm-check-type-exact $f = Fluent<'a'|'b', 'x'|1> */
    $_ = $f->get('b');
    /** @psalm-check-type-exact $_ = 'x'|1|null */
    return $_;
}

function bare(Fluent $f): Fluent
{
    $_ = $f->anything('x');
    /** @psalm-check-type-exact $_ = Fluent<array-key, mixed> */
    return $_;
}

/**
 * @param Fluent<string, int>|null $f
 * @return Fluent<string, int>|null
 */
function nullsafe(?Fluent $f): ?Fluent
{
    $_ = $f?->anything(1);
    /** @psalm-check-type-exact $_ = Fluent<string, int>|null */
    return $_;
}

/**
 * @param Fluent<string, int>&Marker $f
 * @return Fluent<string, int>&Marker
 */
function intersection(Fluent $f): Fluent
{
    $_ = $f->anything(1);
    /** @psalm-check-type-exact $_ = Fluent<string, int>&Marker */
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
    /** @psalm-check-type-exact $_ = Fluent<string, int> */
    return $_;
}

function tag_keeps_its_type(Tagged $t): string
{
    $_ = $t->declaredByTag();
    /** @psalm-check-type-exact $_ = string */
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
    /** @psalm-check-type-exact $_ = int|null */
    return $request->fluent()->name ?? $_;
}

/** A boot macro (tests/Type/macro-fixtures.php) wins over `__call`, on the class and on a subclass. */
function macro_first(Fluent $f, Tagged $t): int
{
    $_ = $f->fixtureFluentMacro('x');
    /** @psalm-check-type-exact $_ = int */
    return $_ + $t->fixtureFluentMacro('x');
}
?>
--EXPECTF--
