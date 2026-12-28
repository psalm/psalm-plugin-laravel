<?php declare(strict_types=1);

/**
 * Each taint needs its own flag set. html: JSON_HEX_TAG | JSON_HEX_AMP (core, which ANDs the bits of constant
 * ternary branches). has_quotes: JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP, AND-ed across a literal union
 * (plugin). Without HEX_AMP an attribute decodes a payload `&lt;` or `&quot;` back to `<` or `"`.
 */
function renderJson(\Illuminate\Http\Request $request): void {
    $v = (string) $request->input('v');

    // html cleared, quotes kept
    echo json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP); // error: TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT); // error: TaintedTextWithQuotes "Detected tainted text with possible quotes"

    // both kept: no HEX_AMP
    echo json_encode($v, JSON_HEX_TAG); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"

    // quotes cleared, html kept: no HEX_TAG
    echo json_encode($v, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); // error: TaintedHtml "Detected tainted HTML"

    // quotes cleared (14 & 78 = 14), html kept: no HEX_TAG in either branch
    echo json_encode($v, $request->boolean('b') ? 14 : 78); // error: TaintedHtml "Detected tainted HTML"
}
?>
