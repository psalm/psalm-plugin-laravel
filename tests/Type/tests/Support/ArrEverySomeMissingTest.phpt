--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('12.22.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Laravel has Arr::every() and Arr::some() only since 12.22.0. On an earlier release the call goes to `Macroable::__callStatic()`, so it must be
 * `mixed` (a stub in `common` would give it a type).
 *
 * @param array<string, int> $array
 */
function test_missing_every(array $array): void
{
    $_every = Arr::every($array, static fn (int $value): bool => $value > 0);
    /** @psalm-check-type-exact $_every = mixed */
    $_some = Arr::some($array, static fn (int $value): bool => $value > 0);
    /** @psalm-check-type-exact $_some = mixed */
}
--EXPECTF--
