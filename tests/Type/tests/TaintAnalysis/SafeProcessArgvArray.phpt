--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/** Laravel runs an argument list without a shell, so a tainted argument cannot start another command. */
function argvFacadeIsSafe(Request $request): void
{
    $argument = (string) $request->input('path');

    Process::run(['git', 'log', '--', $argument]);
    Process::command(['git', 'log', '--', $argument])->run();
}

function argvInstanceIsSafe(Request $request, PendingProcess $pending): void
{
    $pending->start(['git', 'log', '--', (string) $request->input('path')]);
}

function argvPushedIsSafe(Request $request): void
{
    $command = ['git', 'log'];
    $command[] = (string) $request->input('path');

    Process::run($command);
}

function argvSpreadIsSafe(Request $request): void
{
    $arguments = explode(' ', (string) $request->input('arguments'));

    Process::run(['git', ...$arguments]);
}
?>
--EXPECTF--
