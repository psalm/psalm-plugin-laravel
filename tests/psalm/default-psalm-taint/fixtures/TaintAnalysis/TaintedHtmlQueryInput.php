<?php declare(strict_types=1);

function showSearchResults(\Illuminate\Http\Request $request): void {
    echo $request->query('q'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", PossiblyInvalidArgument "Argument 1 of echo expects string, but possibly different type array<array-key, mixed>|null|string provided"
}
?>
