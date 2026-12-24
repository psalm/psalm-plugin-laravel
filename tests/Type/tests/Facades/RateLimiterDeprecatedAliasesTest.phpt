--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('13.49.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Facades\RateLimiter;

function throttle(string $key): int
{
    if (RateLimiter::tooManyAttempts($key, 5)) {
        return RateLimiter::availableIn($key);
    }

    return RateLimiter::hit($key, 60);
}

function retries(string $key): int
{
    return RateLimiter::retriesLeft($key, 5);
}

RateLimiter::definitelyNotAMethod();
?>
--EXPECTF--
DeprecatedMethod on line %d: The method Illuminate\Support\Facades\RateLimiter::hit has been marked as deprecated
DeprecatedMethod on line %d: The method Illuminate\Support\Facades\RateLimiter::retriesLeft has been marked as deprecated
UndefinedMagicMethod on line %d: Magic method Illuminate\Support\Facades\RateLimiter::definitelynotamethod does not exist
