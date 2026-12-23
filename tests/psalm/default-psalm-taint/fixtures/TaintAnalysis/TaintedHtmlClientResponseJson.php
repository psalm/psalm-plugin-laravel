<?php declare(strict_types=1);

/**
 * Http\Client\Response::json() returns decoded JSON from an external HTTP
 * request — it must be treated as a taint source.
 */
function renderApiJson(\Illuminate\Http\Client\Response $response): void {
    echo $response->json('name'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
