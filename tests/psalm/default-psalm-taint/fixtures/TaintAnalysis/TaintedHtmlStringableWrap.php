<?php declare(strict_types=1);

function displayWrapped(\Illuminate\Http\Request $request): void {
    /** @var string $tag */
    $tag = $request->input('tag');

    echo \Illuminate\Support\Str::of('content')->wrap($tag); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
