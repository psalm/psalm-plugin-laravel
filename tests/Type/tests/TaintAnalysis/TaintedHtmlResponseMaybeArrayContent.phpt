--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\ResponseFactory;

/**
 * Only an array literal at the call proves that Laravel sends JSON: a value that may also be a
 * string keeps the html sink.
 */
function spreadThroughHelper(Request $request): void
{
    // the element, a string, is the content
    response(...[(string) $request->input('spread')]);
}

function maybeArrayThroughHelper(Request $request): void
{
    /** @var array<string, string>|string $content */
    $content = $request->input('helper');

    response($content);
}

function maybeArrayThroughConstructor(Request $request): void
{
    /** @var array<string, string>|string $content */
    $content = $request->input('constructor');

    new Response($content);
}

function maybeArrayThroughContract(Request $request): void
{
    /** @var array<string, string>|string $content */
    $content = $request->input('contract');

    response()->make($content);
}

function maybeArrayThroughConcrete(Request $request, ResponseFactory $factory): void
{
    /** @var array<string, string>|string $content */
    $content = $request->input('concrete');

    $factory->make($content);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
