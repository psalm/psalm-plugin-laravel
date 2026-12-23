<?php declare(strict_types=1);

function displayWithSuffix(\Illuminate\Http\Request $request): void {
    /** @var string $name */
    $name = $request->input('name');

    echo \Illuminate\Support\Str::of(' (user)')->prepend($name); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
