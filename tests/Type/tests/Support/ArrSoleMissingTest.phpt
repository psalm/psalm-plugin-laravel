--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('12.4.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Laravel has Arr::sole() only since 12.4.0. On an earlier release the call goes to `Macroable::__callStatic()`, so it must be
 * `mixed` (a stub in `common` would give it a type).
 *
 * @param array<string, int> $array
 */
function test_missing_sole(array $array): void
{
    $_sole = Arr::sole($array);
    /** @psalm-check-type-exact $_sole = mixed */
}
--EXPECTF--
