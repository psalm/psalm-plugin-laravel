<?php declare(strict_types=1);

/**
 * Http\Client\Response::fluent() returns decoded JSON as a Fluent object from
 * an external HTTP response — it must be treated as a taint source.
 */
function renderApiFluent(\Illuminate\Http\Client\Response $response): void {
    echo json_encode($response->fluent()); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
