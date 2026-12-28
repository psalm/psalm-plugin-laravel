<?php declare(strict_types=1);

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;

function notifyWithHtmlString(Request $request): void {
    $string = (string) $request->input('message');
    (new MailMessage())->line(new \Illuminate\Support\HtmlString($string)); // error: TaintedHtml "Detected tainted HTML"
}

/** `toHtmlString()` has no sink of its own: only `line()` can report this. */
function notifyWithStringableHtml(Request $request): void {
    $string = (string) $request->input('message');
    (new MailMessage())->line(str($string)->toHtmlString()); // error: TaintedHtml "Detected tainted HTML"
}

function greetingText(Request $request): string|Htmlable {
    return str((string) $request->input('greeting'))->toHtmlString();
}

function salutationText(Request $request): string|Htmlable {
    return str((string) $request->input('salutation'))->toHtmlString();
}

/** A declared `string|Htmlable` keeps its `Htmlable` half only if the parameter accepts it. */
function notifyWithDeclaredUnion(Request $request): void {
    (new MailMessage())->greeting(greetingText($request)); // error: TaintedHtml "Detected tainted HTML"
    (new MailMessage())->salutation(salutationText($request)); // error: TaintedHtml "Detected tainted HTML"
}
?>
