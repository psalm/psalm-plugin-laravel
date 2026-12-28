--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function notifyWithActionText(\Illuminate\Http\Request $request): void {
    $label = (string) $request->input('label');
    (new \Illuminate\Notifications\Messages\MailMessage())->action($label, 'https://example.com');
}

/** The template escapes the URL, which does not stop a `javascript:` scheme. */
function notifyWithActionUrl(\Illuminate\Http\Request $request): void {
    $url = (string) $request->input('url');
    (new \Illuminate\Notifications\Messages\MailMessage())->action('View', $url);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedUrlScheme on line %d: Detected tainted URL scheme
