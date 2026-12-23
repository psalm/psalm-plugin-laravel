<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Known limitation: Arr::except() deletes through `Arr::forget()`, so a dot key removes a NESTED element
 * (`Arr::except($nested, 'x.b')` returns `['x' => ['c' => 2]]`). The stub types the result as the input
 * (`array<TKey, TValue>`) and keeps the nested value type `array{b: int, c: int}`, although `b` is gone.
 * See the `except()` docblock in stubs/common/Support/Arr.phpstub.
 *
 * ArrSubsetHandler keeps a sealed shape through `except()` only for keys that cannot reach `forget()`'s dot walk.
 * A dotted literal key, or a key that may be dotted while a shape value may hold an array, is declined on a shape
 * too, so the call falls back to the same generic stub answer, which keeps the nested value type.
 */

/** @param array<string, array{b: int, c: int}> $nested */
function except_with_dot_key_keeps_nested_value_type(array $nested): void
{
    $_result = Arr::except($nested, 'x.b');
                                                                                   \Psalm\Testing\assertType('array<string, array{b: int, c: int}>', $_result);
}

/** @param array{x: array{b: int, c: int}, y: int} $shape */
function except_with_dot_key_on_a_shape_falls_back_to_the_generic_stub(array $shape): void
{
    $_result = Arr::except($shape, 'x.b');
                                                                                        \Psalm\Testing\assertType('array<\'x\'|\'y\', array{b: int, c: int}|int>', $_result);
}
