<?php declare(strict_types=1);

function storeLastQuery(\Illuminate\Http\Request $request): void {
    session(['last_query' => $request->input('q')]);
}

function renderSessionData(): void {
    echo session('last_query'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
