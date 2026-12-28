<?php
// psalm-tester: requires laravel/framework <12.60 || >=13 <13.10 || >=14
// psalm-tester: requires symfony/mime ^6.4.40 || ^7.4.12 || ^8.0.12
declare(strict_types=1);

namespace App\Sandbox\MailAddressGuardedByMime;

use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The symfony/mime half of SafeMailAddressGuardedStack.php: the framework is not patched, symfony/mime is, so no
 * address setter is a sink. `htmlControl()` is the positive control.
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
    return response((string) $request->input('email')); // error: TaintedHtml "Detected tainted HTML"
}
?>
