--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\Factory;

/**
 * An injected Process\Factory forwards run(), start() and command() to PendingProcess, whose
 * command arguments are shell sinks, directly and after a fluent `$this` call.
 */

function factoryRunIsTainted(Request $request, Factory $factory): void
{
    $factory->run((string) $request->input('cmd'));
}

function factoryStartIsTainted(Request $request, Factory $factory): void
{
    $factory->start((string) $request->input('cmd'));
}

function factoryCommandStartIsTainted(Request $request, Factory $factory): void
{
    $factory->command((string) $request->input('cmd'))->start();
}

function factoryFluentRunIsTainted(Request $request, Factory $factory): void
{
    $factory->timeout(5)->run((string) $request->input('cmd'));
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
