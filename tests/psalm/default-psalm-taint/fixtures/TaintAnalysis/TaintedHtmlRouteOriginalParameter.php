<?php declare(strict_types=1);

function showOriginalParam(\Illuminate\Routing\Route $route): void {
    echo $route->originalParameter('id'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
