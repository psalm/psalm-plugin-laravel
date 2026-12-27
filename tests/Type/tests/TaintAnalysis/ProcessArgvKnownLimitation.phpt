--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;

/**
 * Accepted false negative of ProcessArgvTaintHandler (see its docblock): both branches push two
 * elements, so their types merge into `string` and hide `sh -c`.
 */
function argvEqualLengthBranches(Request $request, bool $inShell, string $program, string $option): void
{
    $command = ['sudo'];
    if ($inShell) {
        $command[] = 'sh';
        $command[] = '-c';
    } else {
        $command[] = $program;
        $command[] = $option;
    }

    $command[] = (string) $request->input('script');

    Process::run($command);
}
?>
--EXPECTF--
