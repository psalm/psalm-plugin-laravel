<?php declare(strict_types=1);

function renderCollectionFirstDefault(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Support\Collection<int, string> $collection */
    $collection = collect([]);
    echo $collection->first(null, $request->input('fallback')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed|string, expecting string"
}
?>
