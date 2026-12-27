--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Laravel passes an argument list to Symfony Process without a shell, so a tainted argument
 * of a fixed program cannot start another command.
 */

function argvFacadeIsSafe(Request $request): void
{
    $argument = (string) $request->input('path');

    Process::run(['git', 'log', '--', $argument]);
    Process::start(command: ['git', 'log', '--', $argument]);
    Process::command(['git', 'log', '--', $argument])->run();
    Process::timeout(5)->run(['git', 'log', '--', $argument]);
}

function argvInstanceIsSafe(Request $request, Factory $factory, PendingProcess $pending): void
{
    $argument = (string) $request->input('path');

    $factory->run(['git', 'log', '--', $argument]);
    $pending->command(['git', 'log', '--', $argument]);
    $pending->start(['git', 'log', '--', $argument]);
}

/** @param list<string> $options */
function argvBuiltListIsSafe(Request $request, array $options): void
{
    $command = ['git', 'log', ...$options];
    $command[] = (string) $request->input('path');

    Process::run($command);
}
?>
--EXPECTF--
