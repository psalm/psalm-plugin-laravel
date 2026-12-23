<?php declare(strict_types=1);

function showUrlWithoutQuery(\Illuminate\Http\Request $request): void {
    echo $request->fullUrlWithoutQuery(['token']); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
