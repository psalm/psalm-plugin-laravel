<?php
// psalm-tester: requires laravel/framework >=12.39.0 <12.48.0
declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use function Psalm\Testing\assertType;

/** Laravel's own `pool()` element type, see HttpFacadePoolTest.php. */
function test_http_facade_pool(string $u): void
{
    $_pool = Http::pool(fn (Pool $pool): array => [$pool->get($u)]);
    assertType('array<array-key, ConnectionException|RequestException|Response>', $_pool);
}
