--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function notifyWithHtmlString(\Illuminate\Http\Request $request): void {
    $string = (string) $request->input('message');
    (new \Illuminate\Notifications\Messages\MailMessage())->line(new \Illuminate\Support\HtmlString($string));
}

/** `toHtmlString()` has no sink of its own: only `line()` can report this. */
function notifyWithStringableHtml(\Illuminate\Http\Request $request): void {
    $string = (string) $request->input('message');
    (new \Illuminate\Notifications\Messages\MailMessage())->line(str($string)->toHtmlString());
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
