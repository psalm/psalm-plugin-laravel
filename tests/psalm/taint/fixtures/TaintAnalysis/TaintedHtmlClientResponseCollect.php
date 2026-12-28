<?php declare(strict_types=1);

/**
 * Http\Client\Response::collect() returns decoded JSON as a Collection from an
 * external HTTP response — it must be treated as a taint source.
 */
function renderApiCollect(\Illuminate\Http\Client\Response $response): void {
    echo json_encode($response->collect()); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
