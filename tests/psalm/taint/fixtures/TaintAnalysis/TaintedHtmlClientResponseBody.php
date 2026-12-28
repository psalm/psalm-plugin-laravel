<?php declare(strict_types=1);

/**
 * Http\Client\Response::body() returns the raw response body from an external
 * HTTP request — it must be treated as a taint source.
 */
function renderApiBody(\Illuminate\Http\Client\Response $response): void {
    echo $response->body(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
