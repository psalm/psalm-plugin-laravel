<?php
// psalm-tester: requires laravel/framework >=13.19.0
declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * `query()` (HTTP QUERY, Laravel 13.19.0+) sinks its URL like every other verb, on the instance,
 * async and facade forms (`stubs/13.19.0/Http/Client/PendingRequest.phpstub`).
 */

function instanceQuery(Request $request, PendingRequest $r): void { $r->query((string) $request->input('u')); } // error: TaintedSSRF "Detected tainted network request"
function asyncQuery(Request $request, PendingRequest $r): void { $r->async()->query((string) $request->input('u')); } // error: TaintedSSRF "Detected tainted network request"
function facadeQuery(Request $request): void { Http::query((string) $request->input('u')); } // error: TaintedSSRF "Detected tainted network request"
?>
