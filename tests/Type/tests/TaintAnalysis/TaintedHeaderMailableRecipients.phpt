--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\MailAddressCapability::skipIfGuarded();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis
--FILE--
<?php declare(strict_types=1);

/**
 * Mailable cc/bcc/replyTo/from address arguments are header sinks —
 * a user-controlled address can inject CRLF sequences into email headers.
 * Display names are not sinks, see SafeMailDisplayNameAndSubject.phpt.
 */

function mailableFrom(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->from($request->input('email'));
}

function mailableCc(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->cc($request->input('email'));
}

function mailableBcc(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->bcc($request->input('email'));
}

function mailableReplyTo(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->replyTo($request->input('email'));
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
TaintedHeader on line %d: Detected tainted header
TaintedHeader on line %d: Detected tainted header
TaintedHeader on line %d: Detected tainted header
