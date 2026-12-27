--CONFLICTS--
taint-TaintedHtmlSessionArray
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Session\Store;

/**
 * The unique CONFLICTS key runs this file in its own Psalm run: a write under any key in another fixture would reach
 * these reads as well.
 */
function storeSessionArray(Request $request): void {
    session([
        'array_flat' => $request->input('q'),
        'array_nested' => ['name' => $request->input('q'), 'safe' => 'home'],
        'array_dotted.name' => $request->input('q'),
    ]);
}

/** @psalm-taint-sink html $_value */
function renderSessionValue(mixed $_value): void {}

function readSessionArray(Store $session): void {
    renderSessionValue(session('array_flat'));
    renderSessionValue($session->get('array_flat'));

    /** @var array{name: string, safe: string} $nested */
    $nested = session('array_nested');
    renderSessionValue($nested['name']);
    renderSessionValue($nested['safe']); // no issue

    // Laravel reads and writes dotted keys as nested arrays
    renderSessionValue(session('array_nested.name'));
    renderSessionValue(session('array_dotted'));

    /** @var array{array_nested: array{name: string}} $subset */
    $subset = $session->only(['array_nested']);
    renderSessionValue($subset['array_nested']['name']);
}

function readWithTheCallsOwnDefault(Request $request, Store $session): void {
    renderSessionValue($session->get('array_get', $request->input('q')));
    renderSessionValue($session->pull('array_pull', $request->input('q')));
    renderSessionValue($session->remember('array_remember', fn(): mixed => $request->input('q')));
    renderSessionValue(session('array_helper', $request->input('q')));
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
