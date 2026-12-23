<?php declare(strict_types=1);

function showName(\Illuminate\Http\Request $request): void {
    $fluent = $request->fluent('user');
    echo $fluent['name']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
