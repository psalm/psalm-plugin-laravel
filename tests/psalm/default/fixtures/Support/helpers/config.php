<?php declare(strict_types=1);

/**
 * config() return type narrowing based on dot-notation key resolution
 * against the booted Laravel app, with default-arg merge logic.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/752
 */

function config_string_key(): void
{
    $_result = config('app.name');
                                                     \Psalm\Testing\assertType('string', $_result);
}

function config_bool_key(): void
{
    $_result = config('app.debug');
                                                   \Psalm\Testing\assertType('bool', $_result);
}

function config_string_timezone(): void
{
    $_result = config('app.timezone');
                                                     \Psalm\Testing\assertType('string', $_result);
}

function config_missing_key_with_string_default(): void
{
    $_result = config('foo.bar.nonexistent', 'fallback');
                                                     \Psalm\Testing\assertType('string', $_result);
}

function config_missing_key_with_int_default(): void
{
    $_result = config('foo.bar.nonexistent', 42);
                                                  \Psalm\Testing\assertType('int', $_result);
}

function config_missing_key_no_default(): void
{
    $_result = config('foo.bar.nonexistent');
                                                   \Psalm\Testing\assertType('null', $_result);
}

function config_missing_key_with_typed_closure_default(): void
{
    $_result = config('foo.bar.nonexistent', fn (): string => 'fallback');
                                                     \Psalm\Testing\assertType('string', $_result);
}

function config_no_args_returns_repository(): void
{
    $_result = config();
                                                                           \Psalm\Testing\assertType('Illuminate\\Config\\Repository', $_result);
}

function config_setter_form_returns_null(): void
{
    $_result = config(['app.name' => 'Custom']);
                                                   \Psalm\Testing\assertType('null', $_result);
}

function config_dynamic_key_remains_mixed(string $key): void
{
    $_result = config($key);
                                                    \Psalm\Testing\assertType('mixed', $_result);
}

function config_with_named_args_defers_to_stub(): void
{
    // Named args could let `default:` masquerade as the key in a positional
    // scan. The handler bails and the stub's mixed return stands.
    $_result = config(default: 'x', key: 'app.debug');
                                                    \Psalm\Testing\assertType('mixed', $_result);
}
?>
