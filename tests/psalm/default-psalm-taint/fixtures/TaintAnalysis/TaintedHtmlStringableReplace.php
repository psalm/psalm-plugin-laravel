<?php declare(strict_types=1);

function displayReplaced(\Illuminate\Http\Request $request): void {
    /** @var string $replacement */
    $replacement = $request->input('value');

    echo \Illuminate\Support\Str::of('Hello, {name}!')->replace('{name}', $replacement); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
