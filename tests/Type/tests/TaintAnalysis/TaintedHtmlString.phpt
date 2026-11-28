--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function renderBio(\Illuminate\Http\Request $request) {
    $bio = $request->input('bio');

    return new \Illuminate\Support\HtmlString($bio);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
