--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('12.22.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * The methods exist only since Laravel 12.22.0, so an earlier release reports the call.
 *
 * @param array<string, int> $array
 */
function test_missing_every(array $array): void
{
    $_every = Arr::every($array, static fn (int $value): bool => $value > 0);
    $_some = Arr::some($array, static fn (int $value): bool => $value > 0);
}
--EXPECTF--
