<?php declare(strict_types=1);

/**
 * Http\Client\Response::headers() returns all response headers from an external
 * HTTP response — it must be treated as a taint source.
 */
function renderApiHeaders(\Illuminate\Http\Client\Response $response): void {
    echo $response->headers()['Content-Type']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''Content-Type'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
