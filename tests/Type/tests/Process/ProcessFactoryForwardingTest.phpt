--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;

/**
 * Process\Factory::__call() serves a registered macro first, else forwards to a new PendingProcess
 * (`@mixin PendingProcess` in stubs/common/Process/Factory.phpstub). An unknown name still throws at
 * runtime, so it stays reported.
 */
function process_factory_forwards_to_pending_process(Factory $factory): void
{
    $_run = $factory->run('ls');
    /** @psalm-check-type-exact $_run = \Illuminate\Contracts\Process\ProcessResult */

    $_chained = $factory->timeout(5)->run('ls');
    /** @psalm-check-type-exact $_chained = \Illuminate\Contracts\Process\ProcessResult */

    $_started = $factory->start('ls');
    /** @psalm-check-type-exact $_started = \Illuminate\Process\InvokedProcess|\Illuminate\Process\FakeInvokedProcess */

    $_commanded = $factory->command('ls')->start();
    /** @psalm-check-type-exact $_commanded = \Illuminate\Process\InvokedProcess|\Illuminate\Process\FakeInvokedProcess */

    $_faked = $factory->fake();
    /** @psalm-check-type-exact $_faked = Factory&static */

    $_piped = $factory->pipe(['ls', 'wc -l']);
    /** @psalm-check-type-exact $_piped = \Illuminate\Contracts\Process\ProcessResult */

    $_macro = $factory->testProcessFactoryMacro('ls');
    /** @psalm-check-type-exact $_macro = int */

    $factory->notAProcessMethod();
}

/** A faked factory makes PendingProcess return FakeProcessResult / FakeInvokedProcess, so the stub keeps both. */
function pending_process_returns_fakeable_results(PendingProcess $process): void
{
    $_run = $process->run('ls');
    /** @psalm-check-type-exact $_run = \Illuminate\Contracts\Process\ProcessResult */

    $_started = $process->start('ls');
    /** @psalm-check-type-exact $_started = \Illuminate\Process\InvokedProcess|\Illuminate\Process\FakeInvokedProcess */
}
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method Illuminate\Process\Factory::notaprocessmethod does not exist
