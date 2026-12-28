<?php declare(strict_types=1);

function showGreeting(\Illuminate\Http\Request $request): void {
    echo $request->cookie('username'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
