<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

/**
 * env() return type narrowing based on the default value argument.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/707
 */

function env_no_default(): void
{
    $_result = env('FOO');
    assertType('string|null', $_result);
}

function env_null_default(): void
{
    $_result = env('FOO', null);
    assertType('string|null', $_result);
}

function env_string_default(): void
{
    $_result = env('FOO', 'bar');
    assertType('string', $_result);
}

function env_false_default(): void
{
    $_result = env('FOO', false);
    assertType('string|false', $_result);
}

function env_true_default(): void
{
    $_result = env('FOO', true);
    assertType('string|true', $_result);
}

function env_bool_default(bool $default): void
{
    $_result = env('FOO', $default);
    assertType('string|bool', $_result);
}

function env_int_default(int $default): void
{
    $_result = env('FOO', $default);
    assertType('string|int', $_result);
}

function env_literal_int_default(): void
{
    $_result = env('FOO', 42);
    assertType('string|42', $_result);
}

function env_float_default(float $default): void
{
    $_result = env('FOO', $default);
    assertType('string|float', $_result);
}

function env_mixed_default(mixed $default): void
{
    $_result = env('FOO', $default);
    assertType('string|null', $_result);
}

function env_nullable_int_default(?int $default): void
{
    $_result = env('FOO', $default);
    assertType('string|null', $_result);
}

function env_closure_default(): void
{
    $_result = env('FOO', fn(): int => 1);
    assertType('string|1', $_result);
}

function env_closure_nullable_default(): void
{
    $_result = env('FOO', fn(): ?int => null);
    assertType('string|null', $_result);
}

function env_mixed_closure_default(mixed $value): void
{
    $_result = env('FOO', fn(): mixed => $value);
    assertType('string|null', $_result);
}

function env_closure_returning_closure_default(): void
{
    $_result = env('FOO', fn(): \Closure => fn(): int => 1);
    assertType('Closure[pure]():1|string', $_result);
}

function env_void_closure_default(): void
{
    $_result = env('FOO', function (): void {});
    assertType('string|null', $_result);
}

function env_untyped_empty_closure_default(): void
{
    $_result = env('FOO', function () {});
    assertType('string|null', $_result);
}

function env_throwing_closure_default(): void
{
    $_result = env('FOO', fn() => throw new \Exception());
    assertType('string', $_result);
}

function env_never_closure_default(): void
{
    $_result = env('FOO', fn(): never => throw new \Exception());
    assertType('string', $_result);
}

function env_int_or_never_closure_default(int|\Closure $default): void
{
    /** @var int|(\Closure(): never) $default */
    $_result = env('FOO', $default);
    assertType('string|int', $_result);
}

function env_callable_string_default_is_not_invoked(): void
{
    $_result = env('FOO', 'strlen');
    assertType('string', $_result);
}
?>
