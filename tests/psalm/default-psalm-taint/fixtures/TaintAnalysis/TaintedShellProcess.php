<?php declare(strict_types=1);

function convertImage(\Illuminate\Http\Request $request): void {
    $filename = $request->input('filename'); // error: MixedAssignment "Unable to determine the type that $filename is being assigned to"
    $process = new \Illuminate\Process\PendingProcess(); // error: TooFewArguments "Too few arguments for Illuminate\Process\PendingProcess::__construct - expecting factory to be passed"
    $process->run($filename); // error: MixedArgument "Argument 1 of Illuminate\Process\PendingProcess::run cannot be mixed, expecting array<array-key, mixed>|null|string", TaintedShell "Detected tainted shell code"
}
?>
