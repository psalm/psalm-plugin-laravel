--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.22.0');
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('13.22.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Before Laravel 13.22.0, Arr::every() and Arr::some() pass the input straight to `array_all()` / `array_any()`,
 * which throw a TypeError for a Traversable, although the docblock says `iterable`. The `stubs/12.22.0/` stub takes
 * an array only, so a generator is reported.
 */

/** @param Generator<string, int> $generator */
function test_every_rejects_generator(Generator $generator): bool
{
    return Arr::every($generator, static fn (int $value): bool => $value > 0);
}

/** @param Generator<string, int> $generator */
function test_some_rejects_generator(Generator $generator): bool
{
    return Arr::some($generator, static fn (int $value): bool => $value > 0);
}
--EXPECTF--
InvalidArgument on line %d: Argument 1 of Illuminate\Support\Arr::every expects array<array-key, mixed>, but Generator<string, int, mixed, mixed> provided
InvalidArgument on line %d: Argument 1 of Illuminate\Support\Arr::some expects array<array-key, mixed>, but Generator<string, int, mixed, mixed> provided
