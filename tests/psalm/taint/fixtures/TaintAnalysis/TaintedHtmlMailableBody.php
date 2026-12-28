<?php declare(strict_types=1);

function sendCustomHtml(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->html($request->input('body')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::html cannot be mixed, expecting string", TaintedHtml "Detected tainted HTML"
}
?>
