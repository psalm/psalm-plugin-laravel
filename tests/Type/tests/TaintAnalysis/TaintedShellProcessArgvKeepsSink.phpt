--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/** Only an argument list whose literal program does not run the tainted argument is exempt. */
function argvStringCommand(Request $request): void
{
    Process::timeout(5)->run('git log ' . (string) $request->input('path'));
}

function argvTaintedProgram(Request $request): void
{
    Process::run([(string) $request->input('program'), '--version']);
}

function argvUnknownProgram(Request $request, PendingProcess $pending): void
{
    $pending->run(explode(' ', (string) $request->input('command')));
}

function argvShellInterpreter(Request $request): void
{
    Process::run(['sudo', 'bash', '-c', (string) $request->input('script')]);
}

function argvOrString(Request $request, bool $asList): void
{
    $command = (string) $request->input('command');

    Process::run($asList ? ['git', $command] : $command);
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
