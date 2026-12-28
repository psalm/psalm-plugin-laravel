<?php declare(strict_types=1);

function displayInput(\Illuminate\Http\Request $request): void {
    /** @var string $input */
    $input = $request->input('data');

    echo str($input); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
