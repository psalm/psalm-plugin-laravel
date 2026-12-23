<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::map() keeps the input keys and replaces the values with the callback result;
 * Arr::mapWithKeys() takes both key and value from the single pair the callback returns.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2337
 */

/** @param array<string, int> $array */
function test_map_keeps_string_keys(array $array): void
{
    $_result = Arr::map($array, static fn (int $value, string $key): string => $key . $value);
                                                                              \Psalm\Testing\assertType('array<string, non-empty-string>', $_result);
}

/** @param list<int> $list */
function test_map_list_keeps_int_keys(array $list): void
{
    $_result = Arr::map($list, static fn (int $value, int $key): float => (float) ($value * $key));
                                                                        \Psalm\Testing\assertType('array<int<0, max>, float>', $_result);
}

/** @param array<string, int> $array */
function test_map_one_param_callback(array $array): void
{
    $_result = Arr::map($array, static fn (int $value): bool => $value > 0);
                                                                  \Psalm\Testing\assertType('array<string, bool>', $_result);
}

function test_map_empty_array_is_not_non_empty(): void
{
    $_result = Arr::map([], static fn (): int => 1);
                                                              \Psalm\Testing\assertType('array<never, 1>', $_result);
}

/** @param array<string, int> $array */
function test_mapWithKeys_rekeys(array $array): void
{
    $_result = Arr::mapWithKeys($array, static fn (int $value, string $key): array => [$value => $key]);
                                                                 \Psalm\Testing\assertType('array<int, string>', $_result);
}

/** @param list<string> $list */
function test_mapWithKeys_one_param_callback(array $list): void
{
    $_result = Arr::mapWithKeys($list, static fn (string $value): array => [$value => strlen($value)]);
                                                                         \Psalm\Testing\assertType('array<string, int<0, max>>', $_result);
}

/** @param list<string> $list */
function test_map_first_class_callable(array $list): void
{
    $_result = Arr::map($list, ArrMapFixture::shout(...));
                                                                         \Psalm\Testing\assertType('array<int<0, max>, string>', $_result);
}

/** @param array<string, string> $array */
function test_map_static_method_first_class_callable(array $array): void
{
    $_result = Arr::map($array, ArrMapFixture::shout(...));
                                                                    \Psalm\Testing\assertType('array<string, string>', $_result);
}

/** @param list<string> $list */
function test_mapWithKeys_first_class_callable(array $list): void
{
    $_result = Arr::mapWithKeys($list, ArrMapFixture::pair(...));
                                                                    \Psalm\Testing\assertType('array<string, string>', $_result);
}

function test_mapWithKeys_empty_array_is_not_non_empty(): void
{
    $_result = Arr::mapWithKeys([], static fn (): array => ['a' => 1]);
                                                            \Psalm\Testing\assertType('array<\'a\', 1>', $_result);
}

/** @param array<string, int> $array */
function test_map_callback_param_mismatch_is_reported(array $array): void
{
    Arr::map($array, static fn (string $value): string => $value); // error: InvalidScalarArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](int, string):string, but Closure[pure](string):string provided"
}

final class ArrMapFixture
{
    public static function shout(string $value): string
    {
        return $value;
    }

    /** @return array<string, string> */
    public static function pair(string $value): array
    {
        return [$value => $value];
    }
}
