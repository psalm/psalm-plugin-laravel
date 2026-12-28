<?php declare(strict_types=1);

function queueArtisanCommand(\Illuminate\Http\Request $request): void {
    $command = $request->input('task'); // error: MixedAssignment "Unable to determine the type that $command is being assigned to"
    /** @var \Illuminate\Contracts\Console\Kernel $kernel */
    $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->queue($command); // error: MixedArgument "Argument 1 of Illuminate\Contracts\Console\Kernel::queue cannot be mixed, expecting string", TaintedShell "Detected tainted shell code"
}
?>
