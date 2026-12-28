--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Facades\Response as ResponseFacade;

/**
 * `Response::setContent()` sends an array as `application/json`, after the caller's headers, so
 * the browser never renders it as HTML.
 */
function arrayThroughHelper(Request $request): void
{
    response(['message' => (string) $request->input('helper')], 422);
}

function arrayThroughHelperWithHtmlContentType(Request $request): void
{
    response(['message' => (string) $request->input('header')], 200, ['Content-Type' => 'text/html']);
}

function arrayThroughConstructor(Request $request): void
{
    new Response(['message' => (string) $request->input('constructor')]);
}

function arrayThroughContract(Request $request): void
{
    response()->make(['message' => (string) $request->input('contract')]);
}

function arrayThroughFacade(Request $request): void
{
    ResponseFacade::make(['message' => (string) $request->input('facade')]);
}

function arrayThroughConcrete(Request $request, ResponseFactory $factory): void
{
    $factory->make(['message' => (string) $request->input('concrete')]);
}
?>
--EXPECTF--
