<?php
// psalm-tester: requires laravel/framework >=12.42.0
declare(strict_types=1);

use Illuminate\Http\Client\Promises\LazyPromise;
use Illuminate\Support\Facades\Http;
use function Psalm\Testing\assertType;

/** Never the sync Response: a LazyPromise since 12.42, another PromiseInterface before. */
function test_http_facade_async_get(string $u): void
{
    $_asyncGet = Http::async()->get($u);
    assertType('LazyPromise', $_asyncGet);
}
