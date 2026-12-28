<?php
// psalm-tester: requires laravel/framework <12.60 || >=13 <13.10 || >=14
// psalm-tester: requires symfony/mime <6.4.40 || >=7 <7.4.12 || >=8 <8.0.12
declare(strict_types=1);

function sendWelcome(\Illuminate\Http\Request $request): void {
    $mailable = new \Illuminate\Mail\Mailable();
    $mailable->to($request->input('email')); // error: MixedArgument "Argument 1 of Illuminate\Mail\Mailable::to cannot be mixed, expecting array<array-key, mixed>|object|string", TaintedHeader "Detected tainted header"
}
?>
