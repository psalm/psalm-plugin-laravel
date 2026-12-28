<?php
// psalm-tester: requires laravel/framework >=12.42.0
declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\AsyncPendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Client\Promises\LazyPromise;
use function Psalm\Testing\assertType;

// Sync calls always return Response — no union types
function test_sync(PendingRequest $request): void {
    $_get = $request->get('https://example.com');

    $_post = $request->post('https://example.com');
    assertType('Response', $_get);

    $_send = $request->send('GET', 'https://example.com');
    assertType('Response', $_post);

    // Fluent chaining on sync preserves Response return
    $_chained = $request->withUrlParameters(['id' => '1'])->get('https://example.com');
    assertType('Response', $_send);
    assertType('Response', $_chained);
}

// async() narrows to AsyncPendingRequest, HTTP methods return LazyPromise
function test_async(PendingRequest $request): void {
    $_asyncRequest = $request->async();

    $_get = $request->async()->get('https://example.com');
    assertType('AsyncPendingRequest', $_asyncRequest);

    $_post = $request->async()->post('https://example.com');
    assertType('LazyPromise', $_get);

    $_send = $request->async()->send('GET', 'https://example.com');
    assertType('LazyPromise', $_post);
    assertType('LazyPromise', $_send);
}

// async(false) reverts to sync PendingRequest
function test_explicit_sync(PendingRequest $request): void {
    $_result = $request->async(false)->get('https://example.com');
    assertType('Response', $_result);
}

// Fluent chaining preserves async semantics
function test_async_chaining(PendingRequest $request): void {
    $_result = $request->async()->withUrlParameters(['id' => '1'])->get('https://example.com');
    assertType('LazyPromise', $_result);
}
?>
