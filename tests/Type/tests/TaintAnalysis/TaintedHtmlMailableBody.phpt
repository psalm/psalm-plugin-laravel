--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function sendCustomHtml(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->html($request->input('body'));
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
