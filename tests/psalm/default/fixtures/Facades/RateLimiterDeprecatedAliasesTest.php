<?php
// psalm-tester: requires laravel/framework >=13.49.0
declare(strict_types=1);

use Illuminate\Support\Facades\RateLimiter;

function throttle(string $key): int
{
    if (RateLimiter::tooManyAttempts($key, 5)) {
        return RateLimiter::availableIn($key);
    }

    return RateLimiter::hit($key, 60); // error: DeprecatedMethod "The method Illuminate\Support\Facades\RateLimiter::hit has been marked as deprecated"
}

function retries(string $key): int
{
    return RateLimiter::retriesLeft($key, 5); // error: DeprecatedMethod "The method Illuminate\Support\Facades\RateLimiter::retriesLeft has been marked as deprecated"
}

RateLimiter::definitelyNotAMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Support\Facades\RateLimiter::definitelynotamethod does not exist"
?>
