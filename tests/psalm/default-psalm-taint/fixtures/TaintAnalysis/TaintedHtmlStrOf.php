<?php declare(strict_types=1);

function displayName(\Illuminate\Http\Request $request): void {
    /** @var string $name */
    $name = $request->input('name');

    echo \Illuminate\Support\Str::of($name); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
