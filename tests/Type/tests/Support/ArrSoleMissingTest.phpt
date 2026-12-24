--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('12.4.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * The method exists only since Laravel 12.4.0, so an earlier release reports the call.
 *
 * @param array<string, int> $array
 */
function test_missing_sole(array $array): void
{
    $_sole = Arr::sole($array);
}
--EXPECTF--
