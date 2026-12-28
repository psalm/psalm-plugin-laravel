<?php declare(strict_types=1);

/**
 * PendingProcess::command() and ::start() are shell sinks —
 * user-controlled input passed as a command enables arbitrary
 * command execution.
 */

function processCommand(\Illuminate\Http\Request $request): void {
    $process = new \Illuminate\Process\PendingProcess(); // error: TooFewArguments "Too few arguments for Illuminate\Process\PendingProcess::__construct - expecting factory to be passed"
    $process->command($request->input('cmd')); // error: MixedArgument "Argument 1 of Illuminate\Process\PendingProcess::command cannot be mixed, expecting array<array-key, mixed>|string", TaintedShell "Detected tainted shell code"
}

function processStart(\Illuminate\Http\Request $request): void {
    $process = new \Illuminate\Process\PendingProcess(); // error: TooFewArguments "Too few arguments for Illuminate\Process\PendingProcess::__construct - expecting factory to be passed"
    $process->start($request->input('cmd')); // error: MixedArgument "Argument 1 of Illuminate\Process\PendingProcess::start cannot be mixed, expecting array<array-key, mixed>|null|string", TaintedShell "Detected tainted shell code"
}
?>
