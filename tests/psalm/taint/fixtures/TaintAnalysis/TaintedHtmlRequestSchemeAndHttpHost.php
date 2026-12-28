<?php declare(strict_types=1);

function showHost(\Illuminate\Http\Request $request): void {
    echo $request->schemeAndHttpHost(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
