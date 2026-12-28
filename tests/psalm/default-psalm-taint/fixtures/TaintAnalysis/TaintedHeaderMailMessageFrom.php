<?php
// psalm-tester: requires laravel/framework <12.60 || >=13 <13.10 || >=14
// psalm-tester: requires symfony/mime <6.4.40 || >=7 <7.4.12 || >=8 <8.0.12
declare(strict_types=1);

function notifyUser(\Illuminate\Http\Request $request): void {
    $message = new \Illuminate\Notifications\Messages\MailMessage();
    $message->from($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Notifications\Messages\MailMessage::from cannot be mixed, expecting string", TaintedHeader "Detected tainted header"
}
?>
