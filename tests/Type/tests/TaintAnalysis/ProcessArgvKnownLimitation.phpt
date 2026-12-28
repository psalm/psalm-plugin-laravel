--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;

/**
 * Accepted false negative of ProcessArgvTaintHandler (see its docblock): the type of a list built in a loop
 * does not show the elements pushed after it, `sh -c` included.
 *
 * @param list<string> $volumes
 */
function argvShellPushedAfterLoop(Request $request, array $volumes): void
{
    $command = ['docker', 'run'];
    foreach ($volumes as $volume) {
        $command[] = $volume;
    }

    array_push($command, 'sh', '-c', (string) $request->input('script'));

    Process::run($command);
}
?>
--EXPECTF--
