--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/** `Request::collect()` comes from the trait InteractsWithData (#823), and `first()` returns what the collection holds. */
function renderCollectRequestData(\Illuminate\Http\Request $request): void {
    echo $request->collect('name')->first();
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
MixedArgument on line %d: Argument 1 of echo cannot be mixed|null, expecting string
