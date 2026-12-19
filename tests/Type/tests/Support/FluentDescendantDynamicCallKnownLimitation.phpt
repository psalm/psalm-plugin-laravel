--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\FluentDescendantDynamicCallKnownLimitation;

use Illuminate\Support\Fluent;

// Gaps of FluentDescendantUnsealHandler (its docblock and docs/contributing/decisions.md).

/** @extends Fluent<string, int> */
final class Plain extends Fluent {}

/**
 * Psalm keeps one seal flag for `__call` and `__callStatic`, so a static call of an undeclared name on the unsealed
 * subclass (`Macroable::__callStatic()` throws) is no longer reported, as on `Fluent` itself.
 */
function static_call(): mixed
{
    return Plain::undeclaredStatic();
}

/** Only the method seal is lifted: a magic property on the subclass is still reported, unlike on `Fluent`. */
function magic_property(Plain $p): mixed
{
    return $p->name;
}
?>
--EXPECTF--
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Sandbox\FluentDescendantDynamicCallKnownLimitation\Plain::$name is not defined
