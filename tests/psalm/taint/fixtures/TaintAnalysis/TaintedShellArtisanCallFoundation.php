<?php declare(strict_types=1);

function runArtisanCommandViaFoundationKernel(\Illuminate\Http\Request $request): void {
    $command = $request->input('command'); // error: MixedAssignment "Unable to determine the type that $command is being assigned to"
    /** @var \Illuminate\Foundation\Console\Kernel $kernel */
    $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->call($command); // error: MixedArgument "Argument 1 of Illuminate\Foundation\Console\Kernel::call cannot be mixed, expecting Symfony\Component\Console\Command\Command|string", TaintedShell "Detected tainted shell code"
}
?>
