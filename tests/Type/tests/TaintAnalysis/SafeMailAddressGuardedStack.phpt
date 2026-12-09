--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\MailAddressCapability::skipUnlessGuarded();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * #2382: when laravel/framework (12.60+, 13.10+) or symfony/mime (6.4.40+, 7.4.12+, 8.0.12+) already
 * rejects CR/LF in addresses (CVE-2026-45067), a tainted address is not a header injection, so none
 * of the nine address setters is a sink. `htmlControl()` is the positive control: the same tainted source
 * still reaches a sink in this file, and it reports a different issue type (TaintedHtml), so a TaintedHeader
 * from a mail setter is an unexpected issue and fails the test instead of standing in for the control.
 */

function mailableFrom(Request $request): void
{
    (new Mailable())->from((string) $request->input('email'));
}

function mailableTo(Request $request): void
{
    (new Mailable())->to((string) $request->input('email'));
}

function mailableCc(Request $request): void
{
    (new Mailable())->cc((string) $request->input('email'));
}

function mailableBcc(Request $request): void
{
    (new Mailable())->bcc((string) $request->input('email'));
}

function mailableReplyTo(Request $request): void
{
    (new Mailable())->replyTo((string) $request->input('email'));
}

function mailMessageFrom(Request $request): void
{
    (new MailMessage())->from((string) $request->input('email'));
}

function mailMessageReplyTo(Request $request): void
{
    (new MailMessage())->replyTo((string) $request->input('email'));
}

function mailMessageCc(Request $request): void
{
    (new MailMessage())->cc((string) $request->input('email'));
}

function mailMessageBcc(Request $request): void
{
    (new MailMessage())->bcc((string) $request->input('email'));
}

function htmlControl(Request $request): \Symfony\Component\HttpFoundation\Response
{
    return response((string) $request->input('email'));
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
