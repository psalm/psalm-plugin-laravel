--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/** Only an argument list whose fixed program does not run the tainted argument is exempt. */

function argvTaintedProgram(Request $request): void
{
    Process::run([(string) $request->input('program'), '--version']);
}

function argvShellInterpreter(Request $request): void
{
    Process::run(['sudo', 'bash', '-c', (string) $request->input('script')]);
}

function argvUnknownProgram(Request $request, PendingProcess $pending): void
{
    $pending->run(explode(' ', (string) $request->input('command')));
}

function argvUnpackedString(Request $request): void
{
    Process::run(...[(string) $request->input('command')]);
}

/**
 * The loop hides the elements after it from the type, `sh -c` included.
 *
 * @param list<string> $volumes
 */
function argvShellPushedAfterLoop(Request $request, array $volumes): void
{
    $command = ['docker', 'run'];
    foreach ($volumes as $volume) {
        $command[] = '-v';
        $command[] = $volume;
    }

    array_push($command, '/bin/sh', '-c', (string) $request->input('script'));

    Process::run($command);
}

/** A conditional element is merged with its neighbour, which hides `sh -c` in the same way. */
function argvShellPushedConditionally(Request $request, bool $inShell): void
{
    $command = ['sudo'];
    if ($inShell) {
        $command[] = 'sh';
        $command[] = '-c';
    }

    $command[] = (string) $request->input('script');

    Process::run($command);
}

function argvStringKeys(Request $request): void
{
    Process::run(['program' => 'git', 'path' => (string) $request->input('path')]);
}

function argvOrString(Request $request, bool $asList): void
{
    $command = (string) $request->input('command');

    Process::run($asList ? ['git', $command] : $command);
}

/** The exemption belongs to the call: the same list still reaches the shell once it is a string. */
function argvImplodedAfterSafeCall(Request $request): void
{
    $command = ['git', (string) $request->input('path')];

    Process::run($command);
    /** @psalm-trace $command */
    Process::run(implode(' ', $command));
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
Trace on line %d: $command: list{'git', string}
TaintedShell on line %d: Detected tainted shell code
