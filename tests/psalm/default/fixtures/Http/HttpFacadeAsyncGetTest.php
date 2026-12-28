<?php
// psalm-tester: requires laravel/framework <12.42.0
declare(strict_types=1);

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;
use function Psalm\Testing\assertType;

/** Never the sync Response. Since 12.42 it is a LazyPromise, see HttpFacadeAsyncTest.php. */
function test_http_facade_async_get(string $u): void
{
    $_asyncGet = Http::async()->get($u);
    assertType('PromiseInterface', $_asyncGet);
}
