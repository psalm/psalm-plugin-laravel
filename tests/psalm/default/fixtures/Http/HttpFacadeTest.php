<?php declare(strict_types=1);

use Illuminate\Http\Client\AsyncPendingRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use function Psalm\Testing\assertType;

/**
 * `Http::verb()` is typed like the PendingRequest call the facade root forwards to: the facade
 * stub's `@mixin PendingRequest` outranks Laravel's `Response|PromiseInterface` `@method` tags,
 * and the params are the PendingRequest stub's (null, any object, list bodies).
 *
 * @param array<array-key, mixed> $p
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1669
 */
function test_http_facade_verbs(string $u, array $p): void
{
    $_get = Http::get($u);
    assertType('Response', $_get);

    $_post = Http::post($u, null);
    assertType('Response', $_post);

    $_put = Http::put($u, new \stdClass());
    assertType('Response', $_put);

    $_patch = Http::patch($u, $p);
    assertType('Response', $_patch);

    $_delete = Http::delete($u);
    assertType('Response', $_delete);

    $_head = Http::head($u, $p);
    assertType('Response', $_head);

    $_send = Http::send('GET', $u, $p);
    assertType('Response', $_send);

    $_alias = \Http::get($u);
    assertType('Response', $_alias);
}

function test_http_facade_async_toggle(string $u): void
{
    $_async = Http::async();
    assertType('AsyncPendingRequest', $_async);

    $_sync = Http::async(false)->get($u);
    assertType('Response', $_sync);
}

function test_http_facade_chains(string $u): void
{
    $_token = Http::withToken('t')->get($u);
    assertType('Response', $_token);

    $_retry = Http::retry(3)->post($u, []);
    assertType('Response', $_retry);

    $_headers = Http::withHeaders(['a' => 'b'])->acceptJson()->get($u);
    assertType('Response', $_headers);

    // Laravel's own pool() element type: it varies by version, always within Response|Throwable.
    $_pool = Http::pool(fn (\Illuminate\Http\Client\Pool $pool): array => [$pool->get($u)]);
    assertType('array<array-key, Response|\\Throwable>', $_pool);
}

/** Factory-owned methods keep the facade root's types; the mixin does not reach them. */
function test_http_facade_factory_methods(): void
{
    $_fake = Http::fake();
    assertType('Factory', $_fake);

    $_prevent = Http::preventStrayRequests();
    assertType('Factory', $_prevent);

    $_allow = Http::allowStrayRequests();
    assertType('Factory', $_allow);

    $_allowOnly = Http::allowStrayRequests(['https://x.test/*']);
    assertType('Factory', $_allowOnly);

    $_pending = Http::createPendingRequest();
    assertType('PendingRequest', $_pending);

    Http::macro('probe', fn (): int => 1);
    Http::assertSentCount(0);
}

/** The facade stays sealed: a misspelled method is reported, not resolved to mixed. */
function test_http_facade_unknown_method(string $u): void
{
    Http::definitelyNotAMethod($u); // error: UndefinedMagicMethod "Magic method Illuminate\Support\Facades\Http::definitelynotamethod does not exist"
}
?>
