<?php declare(strict_types=1);

namespace App;

use function Psalm\Testing\assertType;

/**
 * A `mixed` key (an element of an untyped array) is resolved like a `string` key, so concatenating the
 * result no longer reports `PossiblyNullOperand` / `PossiblyInvalidOperand` (#1812).
 *
 * @param array{message: mixed} $row
 */
function mixed_key(array $row, mixed $key): string
{
    $_fromMixed = __($key); // error: MixedArgument "Argument 1 of __ cannot be mixed, expecting null|string"
    assertType('string', $_fromMixed);

    $_fromOffset = __($row['message']); // error: MixedArgument "Argument 1 of __ cannot be mixed, expecting null|string"
    assertType('string', $_fromOffset);

    $_viaTrans = trans($key); // error: MixedArgument "Argument 1 of trans cannot be mixed, expecting null|string"
    assertType('string', $_viaTrans);

    return '"' . __($row['message']) . '"'; // error: MixedArgument "Argument 1 of __ cannot be mixed, expecting null|string"
}
?>
