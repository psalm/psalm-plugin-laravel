<?php declare(strict_types=1);

function displayWithPrefix(\Illuminate\Http\Request $request): void {
    /** @var string $id */
    $id = $request->input('id');

    echo \Illuminate\Support\Str::of('ID: ')->append($id); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
