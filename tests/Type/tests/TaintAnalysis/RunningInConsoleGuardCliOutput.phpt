--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * `runningInConsole()` asserts the SAPI is the command line (#2299), and Psalm does not report HTML taint sinks
 * in command-line code: what is echoed there goes to a terminal. The same echo outside the guard is reported.
 */
function guarded_by_facade(Request $request): void {
    if (App::runningInConsole()) {
        echo (string) $request->input('x');
    }
}

function guarded_by_application(Application $app, Request $request): void {
    if ($app->runningInConsole()) {
        echo (string) $request->input('x');
    }
}

function unguarded(Request $request): void {
    echo (string) $request->input('x');
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
