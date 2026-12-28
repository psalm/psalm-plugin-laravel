<?php declare(strict_types=1);

function renderLazyCollectionGetDefault(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Support\LazyCollection<string, string> $collection */
    $collection = new \Illuminate\Support\LazyCollection([]);
    echo $collection->get('key', $request->input('fallback')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed|string, expecting string"
}
?>
