<?php declare(strict_types=1);

function showUrl(\Illuminate\Http\Request $request): void {
    echo $request->fullUrlWithQuery(['page' => 2]); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
