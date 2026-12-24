--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Negative pair of SafeInlineValidateStringCastEscapesHtml (#1979): the cast
 * keeps the escape only for a field the rules cover. A field that no rule
 * names, and a read with no `validate()` call at all, stay tainted.
 */
function renderCastUnvalidatedField(Request $request): void {
    $request->validate(['id' => 'required|uuid']);

    echo (string) $request->input('other');
}

function renderCastWithoutValidate(Request $request): void {
    echo (string) $request->input('id');
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
