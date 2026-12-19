--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.46.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::exceptValues() and Arr::onlyValues() (Laravel 12.46.0+) return a subset of the input,
 * so the key and value types survive; a list input is never a list afterwards.
 */

/** @param array<string, int> $array */
function test_exceptValues_keeps_key_and_value_types(array $array): void
{
    $_result = Arr::exceptValues($array, [1, 2]);
    /** @psalm-check-type-exact $_result = array<string, int> */
}

/** @param list<string> $list */
function test_exceptValues_list_is_not_a_list(array $list): void
{
    $_result = Arr::exceptValues($list, 'a', strict: true);
    /** @psalm-check-type-exact $_result = array<int<0, max>, string> */
}

/** @param array<string, int> $array */
function test_onlyValues_keeps_key_and_value_types(array $array): void
{
    $_result = Arr::onlyValues($array, [1, 2]);
    /** @psalm-check-type-exact $_result = array<string, int> */
}

/** @param list<string> $list */
function test_onlyValues_named_arguments(array $list): void
{
    $_result = Arr::onlyValues(strict: true, values: 'a', array: $list);
    /** @psalm-check-type-exact $_result = array<int<0, max>, string> */
}
--EXPECTF--
