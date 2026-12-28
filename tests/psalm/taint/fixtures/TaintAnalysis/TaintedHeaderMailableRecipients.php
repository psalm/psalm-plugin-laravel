<?php
// psalm-tester: requires laravel/framework <12.60 || >=13 <13.10 || >=14
// psalm-tester: requires symfony/mime <6.4.40 || >=7 <7.4.12 || >=8 <8.0.12
declare(strict_types=1);

/**
 * Mailable cc/bcc/replyTo/from address arguments are header sinks —
 * a user-controlled address can inject CRLF sequences into email headers.
 * Display names are not sinks, see SafeMailDisplayNameAndSubject.php.
 */

function mailableFrom(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->from($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::from cannot be mixed, expecting array<array-key, mixed>|object|string", TaintedHeader "Detected tainted header"
}

function mailableCc(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->cc($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::cc cannot be mixed, expecting array<array-key, mixed>|object|string", TaintedHeader "Detected tainted header"
}

function mailableBcc(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->bcc($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::bcc cannot be mixed, expecting array<array-key, mixed>|object|string", TaintedHeader "Detected tainted header"
}

function mailableReplyTo(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->replyTo($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::replyTo cannot be mixed, expecting array<array-key, mixed>|object|string", TaintedHeader "Detected tainted header"
}
?>
