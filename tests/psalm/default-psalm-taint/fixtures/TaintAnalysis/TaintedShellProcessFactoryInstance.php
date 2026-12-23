<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Process\Factory;

/**
 * An injected Process\Factory forwards run(), start() and command() to PendingProcess, whose
 * command arguments are shell sinks, directly and after a fluent `$this` call.
 */

function factoryRunIsTainted(Request $request, Factory $factory): void
{
    $factory->run((string) $request->input('cmd')); // error: TaintedShell "Detected tainted shell code"
}

function factoryStartIsTainted(Request $request, Factory $factory): void
{
    $factory->start((string) $request->input('cmd')); // error: TaintedShell "Detected tainted shell code"
}

function factoryCommandStartIsTainted(Request $request, Factory $factory): void
{
    $factory->command((string) $request->input('cmd'))->start(); // error: TaintedShell "Detected tainted shell code"
}

function factoryFluentRunIsTainted(Request $request, Factory $factory): void
{
    $factory->timeout(5)->run((string) $request->input('cmd')); // error: TaintedShell "Detected tainted shell code"
}
?>
