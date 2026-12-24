--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * `validateWithBag()` returns the same request input as `validate()`, and both stay sources on a Request
 * subclass, where the inline rules now give the result a shape. On Psalm 6 the source reaches a sink only as a whole
 * argument: `validate([...])['body']` carries none.
 */
abstract class CustomRequest extends Request {}

class StoreRequest extends FormRequest {}

function withBag(Request $request): void {
    echo \implode(',', $request->validateWithBag('comment', ['body' => 'required|string']));
}

function subclassValidate(CustomRequest $request): void {
    echo \implode(',', $request->validate(['body' => 'required|string']));
}

function subclassWithBag(StoreRequest $request): void {
    echo \implode(',', $request->validateWithBag('comment', ['body' => 'required|string']));
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
