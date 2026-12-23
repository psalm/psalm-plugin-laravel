<?php declare(strict_types=1);

/**
 * Http\Client\Response::__toString() returns the response body via string
 * casting — it must be treated as a taint source.
 */
function renderApiResponse(\Illuminate\Http\Client\Response $response): void {
    echo (string) $response; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
