<?php declare(strict_types=1);

function renderCollectionValueDefault(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Support\Collection<int, array{name: string}> $collection */
    $collection = collect([]);
    echo $collection->value('name', $request->input('fallback')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
