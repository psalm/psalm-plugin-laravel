<?php declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Config;

/**
 * Repository::array()/Config::array()/config()->array() are typed from the reflected
 * config value, as get() is, when that value is an array (#2386). `array()` throws on
 * any other value, so a non-array leaf and an unknown key decline to the stub's
 * `array<array-key, mixed>`.
 *
 * `app.providers` is a list of class-name strings whose length varies per Laravel version,
 * so it is only checked by passing it to a `list<string>` parameter, which the stub's
 * `array<array-key, mixed>` would reject as ArgumentTypeCoercion.
 */

/** @param list<string> $_values */
function takes_string_list(array $_values): void {}

function repo_array_keyed(Repository $config): void
{
    $_result = $config->array('auth.defaults');
                                                                                      \Psalm\Testing\assertType('array{guard: string, passwords: string}', $_result);
}

function facade_array_keyed(): void
{
    $_result = Config::array('auth.defaults');
                                                                                      \Psalm\Testing\assertType('array{guard: string, passwords: string}', $_result);
}

function helper_chained_array_keyed(): void
{
    $_result = config()->array('auth.defaults');
                                                                                      \Psalm\Testing\assertType('array{guard: string, passwords: string}', $_result);
}

function repo_array_list_is_accepted_as_a_string_list(Repository $config): void
{
    takes_string_list($config->array('app.providers'));
}

function facade_array_list_is_accepted_as_a_string_list(): void
{
    takes_string_list(Config::array('app.providers'));
}

function helper_chained_array_list_is_accepted_as_a_string_list(): void
{
    takes_string_list(config()->array('app.providers'));
}

function array_non_array_leaf_defers_to_stub(Repository $config): void
{
    // `app.name` is a string: array() would throw at runtime, so the handler declines.
    $_result = $config->array('app.name');
                                                                      \Psalm\Testing\assertType('array<array-key, mixed>', $_result);
}

function facade_array_non_array_leaf_defers_to_stub(): void
{
    $_result = Config::array('app.name');
                                                                      \Psalm\Testing\assertType('array<array-key, mixed>', $_result);
}

function array_unknown_key_defers_to_stub(Repository $config): void
{
    $_result = $config->array('no.such.key', ['fallback']);
                                                                      \Psalm\Testing\assertType('array<array-key, mixed>', $_result);
}

function array_dynamic_key_defers_to_stub(Repository $config, string $key): void
{
    $_result = $config->array($key);
                                                                      \Psalm\Testing\assertType('array<array-key, mixed>', $_result);
}

function facade_array_rejects_scalar_default(): void
{
    // The synthesized facade params keep the stub's `\Closure|array|null` default.
    Config::array('auth.defaults', 'fallback'); // error: InvalidArgument "Argument 2 of Illuminate\Support\Facades\Config::array expects"
}
?>
