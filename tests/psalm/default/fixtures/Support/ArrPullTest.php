<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::pull($array, $key, $default) is `static::get()` followed by `static::forget()`:
 *  - the return type goes through the same resolver as Arr::get() (ArrGetTest);
 *  - the by-reference $array loses the pulled top-level key.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2345
 */

// --- return type: positive ---

/** @param array{name: string, age: int} $data */
function test_pull_known_key(array $data): void
{
    $_name = Arr::pull($data, 'name');
                                                   \Psalm\Testing\assertType('string', $_name);
}

/** @param array{a?: int} $data */
function test_pull_optional_key_no_default(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                      \Psalm\Testing\assertType('int|null', $_value);
}

/** @param array{a?: int} $data */
function test_pull_optional_key_with_default(array $data): void
{
    $_value = Arr::pull($data, 'a', 'fallback');
                                                            \Psalm\Testing\assertType('\'fallback\'|int', $_value);
}

/** @param array{a: int} $data */
function test_pull_absent_key_with_default(array $data): void
{
    $_value = Arr::pull($data, 'z', 'fallback');
                                                        \Psalm\Testing\assertType('\'fallback\'', $_value);
}

/** @param array{user: array{name: string}} $data */
function test_pull_dot_key(array $data): void
{
    $_name = Arr::pull($data, 'user.name');
                                                   \Psalm\Testing\assertType('string', $_name);
}

/** @param array{'a.b': int, a: array{b: string}} $data */
function test_pull_literal_dot_key_wins_over_walk(array $data): void
{
    $_value = Arr::pull($data, 'a.b');
                                                 \Psalm\Testing\assertType('int', $_value);
}

/** A required key never reaches the default, so a Closure default does not matter. */
/** @param array{a: int} $data */
function test_pull_required_key_ignores_closure_default(array $data, Closure $fallback): void
{
    $_value = Arr::pull($data, 'a', $fallback);
                                                 \Psalm\Testing\assertType('int', $_value);
}

// --- return type: handler declines, Psalm's `mixed` survives ---

/** @param array{a: int} $data */
function test_pull_closure_default_deferred(array $data): void
{
    $_value = Arr::pull($data, 'z', static fn (): string => 'fallback');
                                                   \Psalm\Testing\assertType('mixed', $_value);
}

/** @param array{a: int} $data */
function test_pull_dynamic_key(array $data, string $key): void
{
    $_value = Arr::pull($data, $key);
                                                   \Psalm\Testing\assertType('mixed', $_value);
}

/** @param array<string, int> $data */
function test_pull_generic_array(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                   \Psalm\Testing\assertType('mixed', $_value);
}

/** @param array{a: int, ...<string, bool>} $data */
function test_pull_unsealed_shape(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                   \Psalm\Testing\assertType('mixed', $_value);
}

// --- by-ref shape: the pulled top-level key is removed ---

/** @param array{name: string, age: int} $data */
function test_pull_removes_key_from_shape(array $data): void
{
    $_name = Arr::pull($data, 'name');
                                                           \Psalm\Testing\assertType('array{age: int}', $data);
}

/** @param array{a?: int, b: string} $data */
function test_pull_removes_optional_key(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                            \Psalm\Testing\assertType('array{b: string}', $data);
}

/** @param array{only: int} $data */
function test_pull_last_key_leaves_empty_array(array $data): void
{
    $_value = Arr::pull($data, 'only');
                                                               \Psalm\Testing\assertType('array<never, never>', $data);
}

/** @param array{name: string, age: int} $data */
function test_pull_two_keys_in_a_row(array $data): void
{
    $_name = Arr::pull($data, 'name');
    $_age = Arr::pull($data, 'age', 0);
                                               \Psalm\Testing\assertType('int', $_age);
                                                               \Psalm\Testing\assertType('array<never, never>', $data);
}

/** @param array{a: int} $data */
function test_pull_absent_key_keeps_shape(array $data): void
{
    $_value = Arr::pull($data, 'z', 'fallback');
                                                         \Psalm\Testing\assertType('array{a: int}', $data);
}

/** @param array{'a.b': int, c: string} $data */
function test_pull_literal_dot_key_removed_whole(array $data): void
{
    $_value = Arr::pull($data, 'a.b');
                                                            \Psalm\Testing\assertType('array{c: string}', $data);
}

function test_pull_from_array_literal(): void
{
    $data = ['name' => 'x', 'age' => 1];
    $_name = Arr::pull($data, 'name');
                                                         \Psalm\Testing\assertType('array{age: 1}', $data);
}

/** Psalm merges a union of shapes into one shape whose differing keys are optional. */
/** @param array{a: int, b: string}|array{c: int} $data */
function test_pull_union_of_shapes_is_one_merged_shape(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                      \Psalm\Testing\assertType('int|null', $_value);
                                                                      \Psalm\Testing\assertType('array{b?: string, c?: int}', $data);
}

// --- by-ref shape: handler declines, Psalm's own by-ref result (`array`) survives ---

/** @param array{user: array{name: string, id: int}} $data */
function test_pull_dot_key_leaves_psalms_array(array $data): void
{
    $_name = Arr::pull($data, 'user.name');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{'a.b'?: int, a: array{b: string}} $data */
function test_pull_optional_literal_dot_key_declines(array $data): void
{
    $_value = Arr::pull($data, 'a.b');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, ...<string, bool>} $data */
function test_pull_unsealed_shape_keeps_psalms_array(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_dynamic_key_keeps_psalms_array(array $data, string $key): void
{
    $_value = Arr::pull($data, $key);
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_named_arguments_out_of_order(array $data): void
{
    $_value = Arr::pull(key: 'a', array: $data);
                                                 \Psalm\Testing\assertType('int', $_value);
                                                            \Psalm\Testing\assertType('array{b: string}', $data);
}

/** `unset()` keeps the next append index past a removed integer key, which a rebuilt shape cannot say. */
function test_pull_integer_like_key_declines(): void
{
    $data = ['x', 'y'];
    $_value = Arr::pull($data, '1');
    $data[] = 'z';
                                                                            
    $_appended = Arr::get($data, '2'); \Psalm\Testing\assertType('non-empty-array<array-key, mixed>', $data);
                                                      \Psalm\Testing\assertType('mixed', $_appended);
}

/** @param callable-list{object, string} $callback */
function test_pull_from_callable_list_declines(array $callback): void
{
    $_method = Arr::pull($callback, '1');
                                                                       \Psalm\Testing\assertType('array<array-key, mixed>', $callback);
}

/** The remainder of a non-empty shape may be empty, so `b` stays optional. */
/** @param non-empty-array{a?: int, b?: string} $data */
function test_pull_from_non_empty_shape_drops_the_guarantee(array $data): void
{
    $_value = Arr::pull($data, 'a');
                                                            
    $_b = Arr::get($data, 'b'); \Psalm\Testing\assertType('array{b?: string}', $data);
                                                     \Psalm\Testing\assertType('null|string', $_b);
}

/** On a miss Laravel invokes a Closure default before `forget()`, and it may write the array by reference. */
/** @param array{b: int} $data */
function test_pull_closure_default_on_a_possible_miss_declines(array $data, Closure $fallback): void
{
    $_value = Arr::pull($data, 'a', $fallback);
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** A present key never reaches the default. */
/** @param array{a: int, b: int} $data */
function test_pull_closure_default_on_a_present_key_still_rewrites(array $data, Closure $fallback): void
{
    $_value = Arr::pull($data, 'a', $fallback);
                                                         \Psalm\Testing\assertType('array{b: int}', $data);
}

/** `pull()` calls `static::forget()`, which a subclass may override. */
final class ForgetArr extends Arr
{
    #[\Override]
    public static function forget(&$array, $keys): void
    {
        $array = [];
    }

    /** `parent::pull()` resolves to `Arr::pull()`, yet its `static::forget()` still binds to this class. */
    /** @param array{a: int, b: int} $data */
    public static function pullViaParent(array $data): void
    {
        $_value = parent::pull($data, 'a');
                                                                       \Psalm\Testing\assertType('array<array-key, mixed>', $data);
    }
}

/** @param array{a: int, b: int} $data */
function test_pull_inherited_with_overridden_forget_declines(array $data): void
{
    $_value = ForgetArr::pull($data, 'a');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

// --- by-ref shape: later arguments that write the same variable invalidate the pre-call shape ---

/** @param array{a: int, b: string} $data */
function test_pull_nested_pull_in_default_declines(array $data): void
{
    $_value = Arr::pull($data, 'a', Arr::pull($data, 'b'));
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_assignment_in_default_declines(array $data): void
{
    $_value = Arr::pull($data, 'a', $data = ['a' => 1]);
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_with_side_effect_free_arguments_still_rewrites(array $data, int $fallback): void
{
    $_value = Arr::pull($data, 'a', $fallback);
                                                            \Psalm\Testing\assertType('array{b: string}', $data);
}

// --- by-ref shape: control-flow merges ---

/** @param array{a: int, b: string} $data */
function test_pull_in_one_branch_merges_to_optional_key(array $data, bool $cond): void
{
    if ($cond) {
        $_value = Arr::pull($data, 'a');
                                                                \Psalm\Testing\assertType('array{b: string}', $data);
    }

                                                                     \Psalm\Testing\assertType('array{a?: int, b: string}', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_in_a_loop_merges_to_optional_key(array $data, int $times): void
{
    for ($i = 0; $i < $times; $i++) {
        $_value = Arr::pull($data, 'a');
    }

                                                                     \Psalm\Testing\assertType('array{a?: int, b: string}', $data);
}

// --- by-ref shape: variables sharing storage keep Psalm's `array` ---

/** Psalm marks a static local on the analyzer, not the context; a recursive call may reset it. */
function test_pull_on_static_local_declines(): void
{
    static $data;
    $data = ['a' => 1, 'b' => 2];
    $_value = Arr::pull($data, 'a');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** @param array{a: int, b: string} $data */
function test_pull_on_reference_source_declines(array $data): void
{
    $alias = &$data;
    $_value = Arr::pull($data, 'a');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
                                                                    \Psalm\Testing\assertType('array<array-key, mixed>', $alias);
}

/** @param array{a: int, b: string} $data */
function test_pull_on_reference_alias_declines(array $data): void
{
    $alias = &$data;
    $_value = Arr::pull($alias, 'a');
                                                                    \Psalm\Testing\assertType('array<array-key, mixed>', $alias);
}

function test_pull_on_variable_captured_by_reference(): void
{
    $data = ['a' => 1, 'b' => 'x'];
    $pull = static function () use (&$data): void {
        Arr::pull($data, 'a');
    };
    $pull();
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/**
 * @param array{a: int, b: string} $data
 * @param array{string} $rest
 */
function test_pull_unpacked_arguments_decline(array $data, array $rest): void
{
    $_value = Arr::pull($data, ...$rest);
                                                   \Psalm\Testing\assertType('mixed', $_value);
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/**
 * A by-reference parameter of the enclosing function shares storage with the caller's variable, so
 * the rewrite declines and Psalm's `array` stays. The @param-out spells out that out type.
 *
 * @param array{a: int, b: string} $data
 * @param-out array<array-key, mixed> $data
 */
function test_pull_on_by_reference_parameter_declines(array &$data): void
{
    $_value = Arr::pull($data, 'a');
                                                                   \Psalm\Testing\assertType('array<array-key, mixed>', $data);
}

/** `is_object()` narrows `callable` to a callable object, which may be a Closure that `value()` invokes. */
/** @param array{a: int} $data */
function test_pull_callable_object_default_deferred(array $data, callable $fallback): void
{
    if (is_object($fallback)) {
        $_value = Arr::pull($data, 'z', $fallback);
                                                       \Psalm\Testing\assertType('mixed', $_value);
    }
}

/** @param array{a: int} $data */
function test_get_callable_object_default_deferred(array $data, callable $fallback): void
{
    if (is_object($fallback)) {
        $_value = Arr::get($data, 'z', $fallback);
                                                       \Psalm\Testing\assertType('mixed', $_value);
    }
}

/** `pull()` calls `static::get()`, so a subclass overriding `get()` changes the result. */
final class PullArr extends Arr
{
    #[\Override]
    public static function get($array, $key, $default = null): int
    {
        return 42;
    }

    /** `parent::pull()` resolves to `Arr::pull()`, yet its `static::get()` still binds to this class. */
    /** @param array{a: int} $data */
    public static function pullViaParent(array $data): void
    {
        $_value = parent::pull($data, 'z');
                                                       \Psalm\Testing\assertType('mixed', $_value);
    }
}

/** @param array{a: int} $data */
function test_pull_inherited_with_overridden_get(array $data): void
{
    $_value = PullArr::pull($data, 'z');
                                                   \Psalm\Testing\assertType('mixed', $_value);
}

/** The by-reference array is written by a later argument before Laravel reads it. */
/** @param array{a: int} $data */
function test_pull_later_argument_writes_the_array(array $data): void
{
    $_value = Arr::pull($data, 'z', $data = ['z' => 42]);
                                                   \Psalm\Testing\assertType('mixed', $_value);
}
?>
