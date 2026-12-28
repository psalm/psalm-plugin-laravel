<?php declare(strict_types=1);

function renderBreadcrumb(\Illuminate\Http\Request $request): void {
    echo $request->path(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
