<?php declare(strict_types=1);

/**
 * Http\Client\Response::object() returns decoded JSON as an object from an
 * external HTTP response — it must be treated as a taint source.
 */
function renderApiObject(\Illuminate\Http\Client\Response $response): void {
    echo json_encode($response->object()); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
