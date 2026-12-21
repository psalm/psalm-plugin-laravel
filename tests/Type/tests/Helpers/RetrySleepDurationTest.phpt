--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.55.0');
--FILE--
<?php declare(strict_types=1);

use Carbon\CarbonInterval;

// Laravel 12.55+ retry() accepts a CarbonInterval as the sleep duration, directly or returned by
// the closure, which receives the attempt number and the caught exception.

function retry_interval(): int
{
    return retry(3, fn (): int => 1, CarbonInterval::milliseconds(100));
}

function retry_closure_returns_int(): int
{
    return retry(3, fn (): int => 1, fn (int $attempts): int => 100 * $attempts);
}

function retry_closure_returns_interval(): int
{
    return retry(3, fn (): int => 1, fn (int $attempts, Throwable $e): CarbonInterval => CarbonInterval::milliseconds($attempts * \strlen($e->getMessage())));
}

function retry_closure_returns_int_or_interval(): int
{
    return retry(3, fn (): int => 1, fn (int $attempts): CarbonInterval|int => $attempts > 1 ? CarbonInterval::seconds(1) : 100);
}

function retry_interval_without_closure_params(): int
{
    return retry(3, fn (): int => 1, fn (): CarbonInterval => CarbonInterval::milliseconds(100));
}

function retry_static_closure_duration(): int
{
    return retry(3, fn (): int => 1, static fn (int $attempts): int => $attempts);
}

function retry_backoff_list_with_when(): int
{
    return retry([100, 200], fn (): int => 1, CarbonInterval::milliseconds(100), fn (Throwable $e): bool => $e instanceof RuntimeException);
}

function retry_backoff_with_intervals(): int
{
    return retry([
        CarbonInterval::milliseconds(100),
        fn (int $attempt): CarbonInterval => CarbonInterval::milliseconds($attempt * 100),
    ], fn (): int => 1);
}

function retry_interval_union_variable(CarbonInterval|int $duration): int
{
    return retry(3, fn (): int => 1, $duration);
}

// The previously accepted shapes and the callback result flow stay intact.
function retry_int_duration(string $value): string
{
    $result = retry(3, fn (): string => $value, 100);
    /** @psalm-check-type-exact $result = string */

    return $result;
}

function retry_default_duration(): int
{
    return retry(3, fn (): int => 1);
}

// A duration is an int, a CarbonInterval or a closure returning one of them.
function retry_string_duration(): int
{
    return retry(3, fn (): int => 1, 'x');
}

function retry_date_interval_duration(): int
{
    return retry(3, fn (): int => 1, new DateInterval('PT1S'));
}

function retry_closure_returns_string(): int
{
    return retry(3, fn (): int => 1, fn (): string => 'x');
}

function retry_closure_returns_date_interval(): int
{
    return retry(3, fn (): int => 1, fn (): DateInterval => new DateInterval('PT1S'));
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 3 of retry expects Carbon\CarbonInterval|Closure[impure](int, Throwable):(Carbon\CarbonInterval|int)|int, but 'x' provided
ArgumentTypeCoercion on line %d: Argument 3 of retry expects Carbon\CarbonInterval|Closure[impure](int, Throwable):(Carbon\CarbonInterval|int)|int, but parent type DateInterval provided
InvalidArgument on line %d: Argument 3 of retry expects Carbon\CarbonInterval|Closure[impure](int, Throwable):(Carbon\CarbonInterval|int)|int, but Closure[pure]():'x' provided
ArgumentTypeCoercion on line %d: Argument 3 of retry expects Carbon\CarbonInterval|Closure[impure](int, Throwable):(Carbon\CarbonInterval|int)|int, but parent type Closure[pure]():DateInterval provided
