<?php declare(strict_types=1);

function queueArtisanCommandViaFoundationKernel(\Illuminate\Http\Request $request): void {
    $command = $request->input('task'); // error: MixedAssignment "Unable to determine the type that $command is being assigned to"
    /** @var \Illuminate\Foundation\Console\Kernel $kernel */
    $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->queue($command); // error: MixedArgument "Argument 1 of Illuminate\Foundation\Console\Kernel::queue cannot be mixed, expecting string", TaintedShell "Detected tainted shell code"
}
?>
