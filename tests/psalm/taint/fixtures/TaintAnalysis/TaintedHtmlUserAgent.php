<?php declare(strict_types=1);

function logVisitor(\Illuminate\Http\Request $request): void {
    echo $request->userAgent(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
