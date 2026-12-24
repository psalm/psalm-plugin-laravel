--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\FluentDynamicCallKnownLimitation;

use Illuminate\Support\Fluent;

// Psalm keeps one seal flag for `__call` and `__callStatic`: with the `Fluent` stub leaving the class unsealed,
// a static call of an undeclared name (`Macroable::__callStatic()` throws unless a macro exists) is `mixed` and
// no longer reported. See the docblock of stubs/common/Support/Fluent.phpstub.
function static_call(): mixed
{
    return Fluent::undeclared();
}

// Costs of the stub re-declaration, as for every stubbed Laravel class (docs/contributing/decisions.md, `Fluent`
// known gaps): Psalm skips signature checks against a stubbed parent and `UnsafeInstantiation` for a class that is not
// user-defined.

/**
 * A native type on a parameter Laravel leaves untyped is a fatal error in PHP.
 *
 * @extends Fluent<string, int>
 */
final class IncompatibleOverride extends Fluent
{
    /** @param mixed $default */
    #[\Override]
    public function get(string $key, $default = null): mixed
    {
        return $default;
    }
}

function unsafe_instantiation(Fluent $prototype): Fluent
{
    return new $prototype();
}
?>
--EXPECTF--
