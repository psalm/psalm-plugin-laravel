<?php declare(strict_types=1);

namespace App;

use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;
use function Psalm\Testing\assertType;

/**
 * Process\Factory::__call() serves a registered macro first, else forwards to a new PendingProcess
 * (`@mixin PendingProcess` in stubs/common/Process/Factory.phpstub). An unknown name still throws at
 * runtime, so it stays reported.
 */
function process_factory_forwards_to_pending_process(Factory $factory): void
{
    $_run = $factory->run('ls');

    $_chained = $factory->timeout(5)->run('ls');
    assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_run);

    $_started = $factory->start('ls');
    assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_chained);

    $_commanded = $factory->command('ls')->start();
    assertType('\\Illuminate\\Process\\InvokedProcess|\\Illuminate\\Process\\FakeInvokedProcess', $_started);

    $_faked = $factory->fake();
    assertType('\\Illuminate\\Process\\InvokedProcess|\\Illuminate\\Process\\FakeInvokedProcess', $_commanded);

    $_piped = $factory->pipe(['ls', 'wc -l']);
    assertType('Factory', $_faked);

    $_macro = $factory->testProcessFactoryMacro('ls');
    assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_piped);

    $factory->notAProcessMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Process\Factory::notaprocessmethod does not exist"
    assertType('int', $_macro);
}

/** A faked factory makes PendingProcess return FakeProcessResult / FakeInvokedProcess, so the stub keeps both. */
function pending_process_returns_fakeable_results(PendingProcess $process): void
{
    $_run = $process->run('ls');

    $_started = $process->start('ls');
    assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_run);
    assertType('\\Illuminate\\Process\\InvokedProcess|\\Illuminate\\Process\\FakeInvokedProcess', $_started);
}
?>
