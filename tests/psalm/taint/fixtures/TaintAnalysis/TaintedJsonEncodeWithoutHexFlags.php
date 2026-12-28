<?php declare(strict_types=1);

function noFlags(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function unrelatedFlag(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v, JSON_UNESCAPED_SLASHES); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function dynamicFlags(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v, (int) $request->input('flags')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/** A deliberately pinned false positive: HEX_TAG is always set at runtime here, but the value is not a literal. */
function nonLiteralOr(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v, (int) $request->input('flags') | JSON_HEX_TAG); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/**
 * Psalm passes a spread of a known shape by position, so the handler reads the literal flags and drops the
 * quotes. Psalm core only trusts constant flag expressions, so it keeps the HTML taint.
 */
function spreadFlagsLiteral(\Illuminate\Http\Request $request): void {
    $args = [(string) $request->input('v'), 15];
    echo json_encode(...$args); // error: TaintedHtml "Detected tainted HTML"
}

/** The named `flags: 15` sets every JSON_HEX_* flag, so neither taint remains. */
function spreadWithNamedFlags(\Illuminate\Http\Request $request): void {
    $args = [(string) $request->input('v')];
    echo json_encode(...$args, flags: 15);
}

/**
 * A spread of an unknown shape may carry any flags, so both taints stay.
 *
 * @param list<int<1, 2147483647>> $flags
 */
function spreadUnknownShape(\Illuminate\Http\Request $request, array $flags): void {
    echo json_encode((string) $request->input('v'), ...$flags); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/** Every possible value must carry the flag: 0 does not, so the union proves nothing. */
function unionWithoutHexTag(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v, $request->boolean('b') ? 15 : 0); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/** A call through a first-class callable without flags keeps both taints, like a direct call. */
function firstClassCallable(\Illuminate\Http\Request $request): void {
    $encode = json_encode(...);
    echo $encode((string) $request->input('v')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/** Without JSON_HEX_AMP an attribute decodes a payload `&quot;` back to `"`, so APOS|QUOT keeps both. */
function quoteFlagsWithoutHexAmp(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    echo json_encode($v, JSON_HEX_APOS | JSON_HEX_QUOT); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo json_encode($v, JSON_HEX_QUOT); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
