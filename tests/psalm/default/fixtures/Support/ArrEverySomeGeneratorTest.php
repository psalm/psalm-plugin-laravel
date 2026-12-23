<?php
// psalm-tester: requires laravel/framework >=13.22.0
declare(strict_types=1);

use Illuminate\Support\Arr;
use function Psalm\Testing\assertType;

/**
 * Laravel 13.22.0 made Arr::every() and Arr::some() accept any iterable, so a generator types the callback params;
 * its key type is unbounded because a generator may yield any key. Earlier releases throw a TypeError for a
 * generator, see ArrEverySomeGeneratorRejectedTest.php.
 */

/** @param Generator<string, int> $generator */
function test_every_accepts_generator(Generator $generator): bool
{
    return Arr::every($generator, static function ($value, $key): bool {
        $_value = $value;
        $_key = $key;
        assertType('int', $_value);
        assertType('string', $_key);

        return $value > 0 && $key !== '';
    });
}

/** @param Generator<string, int> $generator */
function test_some_accepts_generator(Generator $generator): bool
{
    return Arr::some($generator, static function ($value, $key): bool {
        $_value = $value;
        $_key = $key;
        assertType('int', $_value);
        assertType('string', $_key);

        return $value > 0 && $key !== '';
    });
}

/** @param Generator<float, int> $generator */
function test_generator_key_is_not_limited_to_array_keys(Generator $generator): bool
{
    return Arr::every($generator, static function ($value, $key): bool {
        $_key = $key;
        assertType('float', $_key);

        return $value > 0 && $key > 0.0;
    });
}
