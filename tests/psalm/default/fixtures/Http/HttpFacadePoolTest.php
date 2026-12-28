<?php
// psalm-tester: requires laravel/framework >=12.48.0
declare(strict_types=1);

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use function Psalm\Testing\assertType;

/**
 * Laravel's own `pool()` element type. HttpFacadePoolBefore1239Test.php and HttpFacadePoolBefore1248Test.php have the
 * earlier ones.
 */
function test_http_facade_pool(string $u): void
{
    $_pool = Http::pool(fn (Pool $pool): array => [$pool->get($u)]);
    assertType('array<array-key, Response|\Throwable>', $_pool);
}
