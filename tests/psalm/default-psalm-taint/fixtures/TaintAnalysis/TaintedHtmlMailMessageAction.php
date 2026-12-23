<?php declare(strict_types=1);

function notifyWithAction(\Illuminate\Http\Request $request): void {
    $message = new \Illuminate\Notifications\Messages\MailMessage();
    $message->action($request->input('label'), $request->input('url')); // error: MixedArgument "Argument 1 of Illuminate\Notifications\Messages\MailMessage::action cannot be mixed, expecting string", TaintedHtml "Detected tainted HTML", MixedArgument "Argument 2 of Illuminate\Notifications\Messages\MailMessage::action cannot be mixed, expecting string", TaintedHtml "Detected tainted HTML"
}
?>
