--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * A `regex:` rule keeps the taint its pattern doesn't exclude, and a `not_regex:` rule excludes nothing.
 */
function showUnanchored(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => 'required|string|regex:/[a-z]+/']);
    echo $data['version'];
}

/** `$` without `D` accepts a trailing newline */
function sendDollarHeader(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => 'required|string|regex:/^[a-z]+$/']);
    header('X-Version: ' . $data['version']);
}

function showNotRegex(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => 'required|string|not_regex:/^[a-z]+$/']);
    echo $data['version'];
}

function showVariablePattern(\Illuminate\Http\Request $request, string $characters): void {
    $data = $request->validate(['version' => ['required', 'string', 'regex:/^[' . $characters . ']+$/D']]);
    echo $data['version'];
}

/** The space makes Laravel split the parameter at the comma and run only `/^[A-Z]/` */
function showSpacedRegex(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => 'required|string| regex:/^[A-Z]/,/[0-9]$/D']);
    echo $data['version'];
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHeader on line %d: Detected tainted header
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
