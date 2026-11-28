--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function renderComment(\Illuminate\Http\Request $request) {
    $comment = $request->input('comment');

    return new \Illuminate\Http\Response($comment);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
