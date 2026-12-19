--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Known limitation: Arr::except() deletes through `Arr::forget()`, so a dot key removes a NESTED element
 * (`Arr::except($nested, 'x.b')` returns `['x' => ['c' => 2]]`). The stub types the result as the input
 * (`array<TKey, TValue>`) and keeps the nested value type `array{b: int, c: int}`, although `b` is gone.
 * See the `except()` docblock in stubs/common/Support/Arr.phpstub.
 */

/** @param array<string, array{b: int, c: int}> $nested */
function except_with_dot_key_keeps_nested_value_type(array $nested): void
{
    $_result = Arr::except($nested, 'x.b');
    /** @psalm-check-type-exact $_result = array<string, array{b: int, c: int}> */
}
--EXPECTF--
