<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/** Only an argument list whose literal program does not run the tainted argument is exempt. */
function argvStringCommand(Request $request): void
{
    Process::timeout(5)->run('git log ' . (string) $request->input('path')); // error: TaintedShell "Detected tainted shell code"
}

function argvTaintedProgram(Request $request): void
{
    Process::run([(string) $request->input('program'), '--version']); // error: TaintedShell "Detected tainted shell code"
}

function argvUnknownProgram(Request $request, PendingProcess $pending): void
{
    $pending->run(explode(' ', (string) $request->input('command'))); // error: TaintedShell "Detected tainted shell code"
}

function argvShellInterpreter(Request $request): void
{
    Process::run(['sudo', 'bash', '-c', (string) $request->input('script')]); // error: TaintedShell "Detected tainted shell code"
}

function argvOrString(Request $request, bool $asList): void
{
    $command = (string) $request->input('command');

    Process::run($asList ? ['git', $command] : $command); // error: TaintedShell "Detected tainted shell code"
}
?>
