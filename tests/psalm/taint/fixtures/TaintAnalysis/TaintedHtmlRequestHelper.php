<?php declare(strict_types=1);

function renderTitle(): void {
    echo request('title'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
