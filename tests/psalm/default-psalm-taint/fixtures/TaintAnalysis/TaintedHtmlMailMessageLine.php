<?php declare(strict_types=1);

function notifyWithContent(\Illuminate\Http\Request $request): void {
    $message = new \Illuminate\Notifications\Messages\MailMessage();
    $message->line($request->input('message')); // error: TaintedHtml "Detected tainted HTML"
}
?>
