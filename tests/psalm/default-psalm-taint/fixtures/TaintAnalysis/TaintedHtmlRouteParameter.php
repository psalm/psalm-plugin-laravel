<?php declare(strict_types=1);

function showRouteParam(\Illuminate\Routing\Route $route): void {
    echo $route->parameter('id'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", PossiblyInvalidArgument "Argument 1 of echo expects string, but possibly different type null|object|string provided"
}
?>
