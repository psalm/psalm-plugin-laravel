<?php
// psalm-tester: requires laravel/framework >=12.43.0
declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Promises\LazyPromise;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * An unknown `async()` flag keeps both modes on the facade, as on the instance form, instead of
 * silently picking the sync one.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1669
 */
function test_http_facade_async_flag(PendingRequest $r, string $u, bool $flag): void
{
    $_facade = Http::async($flag)->get($u);
                                                                  

    $_instance = $r->async($flag)->get($u); \Psalm\Testing\assertType('LazyPromise|Response', $_facade);
                                                                     \Psalm\Testing\assertType('LazyPromise|Response', $_instance);
}
?>
