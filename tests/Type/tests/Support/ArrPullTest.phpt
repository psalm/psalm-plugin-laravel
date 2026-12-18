--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::pull($array, $key, $default) is `static::get()` followed by `static::forget()`, so the return type
 * goes through the same resolver as Arr::get() (ArrGetTest).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2345
 */

// --- return type: positive ---

/** @param array{name: string, age: int} $data */
function test_pull_known_key(array $data): void
{
    $_name = Arr::pull($data, 'name');
    /** @psalm-check-type-exact $_name = string */
}

/** @param array{a?: int} $data */
function test_pull_optional_key_no_default(array $data): void
{
    $_value = Arr::pull($data, 'a');
    /** @psalm-check-type-exact $_value = int|null */
}

/** @param array{a?: int} $data */
function test_pull_optional_key_with_default(array $data): void
{
    $_value = Arr::pull($data, 'a', 'fallback');
    /** @psalm-check-type-exact $_value = 'fallback'|int */
}

/** @param array{a: int} $data */
function test_pull_absent_key_with_default(array $data): void
{
    $_value = Arr::pull($data, 'z', 'fallback');
    /** @psalm-check-type-exact $_value = 'fallback' */
}

/** @param array{user: array{name: string}} $data */
function test_pull_dot_key(array $data): void
{
    $_name = Arr::pull($data, 'user.name');
    /** @psalm-check-type-exact $_name = string */
}

/** @param array{'a.b': int, a: array{b: string}} $data */
function test_pull_literal_dot_key_wins_over_walk(array $data): void
{
    $_value = Arr::pull($data, 'a.b');
    /** @psalm-check-type-exact $_value = int */
}

/** Psalm merges a union of shapes into one shape whose differing keys are optional. */
/** @param array{a: int, b: string}|array{c: int} $data */
function test_pull_union_of_shapes_is_one_merged_shape(array $data): void
{
    $_value = Arr::pull($data, 'a');
    /** @psalm-check-type-exact $_value = int|null */
}

/** @param array{a: int, b: string} $data */
function test_pull_named_arguments_out_of_order(array $data): void
{
    $_value = Arr::pull(key: 'a', array: $data);
    /** @psalm-check-type-exact $_value = int */
}

/** A required key never reaches the default, so a Closure default does not matter. */
/** @param array{a: int} $data */
function test_pull_required_key_ignores_closure_default(array $data, Closure $fallback): void
{
    $_value = Arr::pull($data, 'a', $fallback);
    /** @psalm-check-type-exact $_value = int */
}

// --- return type: handler declines, Psalm's `mixed` survives ---

/** @param array{a: int} $data */
function test_pull_closure_default_deferred(array $data): void
{
    $_value = Arr::pull($data, 'z', static fn (): string => 'fallback');
    /** @psalm-check-type-exact $_value = mixed */
}

/** @param array{a: int} $data */
function test_pull_dynamic_key(array $data, string $key): void
{
    $_value = Arr::pull($data, $key);
    /** @psalm-check-type-exact $_value = mixed */
}

/** @param array<string, int> $data */
function test_pull_generic_array(array $data): void
{
    $_value = Arr::pull($data, 'a');
    /** @psalm-check-type-exact $_value = mixed */
}

/** @param array{a: int, ...<string, bool>} $data */
function test_pull_unsealed_shape(array $data): void
{
    $_value = Arr::pull($data, 'a');
    /** @psalm-check-type-exact $_value = mixed */
}

/**
 * @param array{a: int, b: string} $data
 * @param array{string} $rest
 */
function test_pull_unpacked_arguments_decline(array $data, array $rest): void
{
    $_value = Arr::pull($data, ...$rest);
    /** @psalm-check-type-exact $_value = mixed */
}

/** `is_object()` narrows `callable` to a callable object, which may be a Closure that `value()` invokes. */
/** @param array{a: int} $data */
function test_pull_callable_object_default_deferred(array $data, callable $fallback): void
{
    if (is_object($fallback)) {
        $_value = Arr::pull($data, 'z', $fallback);
        /** @psalm-check-type-exact $_value = mixed */
    }
}

/** @param array{a: int} $data */
function test_get_callable_object_default_deferred(array $data, callable $fallback): void
{
    if (is_object($fallback)) {
        $_value = Arr::get($data, 'z', $fallback);
        /** @psalm-check-type-exact $_value = mixed */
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
        /** @psalm-check-type-exact $_value = mixed */
    }
}

/** @param array{a: int} $data */
function test_pull_inherited_with_overridden_get(array $data): void
{
    $_value = PullArr::pull($data, 'z');
    /** @psalm-check-type-exact $_value = mixed */
}

/** The by-reference array is written by a later argument before Laravel reads it. */
/** @param array{a: int} $data */
function test_pull_later_argument_writes_the_array(array $data): void
{
    $_value = Arr::pull($data, 'z', $data = ['z' => 42]);
    /** @psalm-check-type-exact $_value = mixed */
}
?>
--EXPECTF--
