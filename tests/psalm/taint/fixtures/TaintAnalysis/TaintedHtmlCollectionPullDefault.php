<?php declare(strict_types=1);

function renderCollectionPullDefault(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Support\Collection<string, string> $collection */
    $collection = collect([]);
    echo $collection->pull('key', $request->input('fallback')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed|string, expecting string"
}
?>
