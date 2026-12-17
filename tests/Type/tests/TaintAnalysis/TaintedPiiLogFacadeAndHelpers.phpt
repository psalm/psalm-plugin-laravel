--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Support\Facades\Log;

/** @psalm-taint-source pii */
function personalData(): string
{
    return 'jane@example.com';
}

function logFacadeMessage(): void {
    Log::info('Login of ' . personalData());
}

function logFacadeContext(): void {
    Log::warning('Login', ['email' => personalData()]);
}

function logFacadeLevel(): void {
    Log::log('debug', personalData());
}

function loggerHelperMessage(): void {
    logger(personalData());
}

/** @psalm-taint-source pii */
function maybePersonalData(): ?string
{
    return null;
}

function loggerHelperNullableMessage(): void {
    logger(maybePersonalData());
}

function loggerHelperContext(): void {
    logger('Login', ['email' => personalData()]);
}

/** Without a message `logger()` only returns the logger: nothing is written. */
function loggerHelperWithoutMessage(): void {
    logger(null, ['email' => personalData()]);
}

function infoHelperMessage(): void {
    info(personalData());
}

function infoHelperContext(): void {
    info('Login', ['email' => personalData()]);
}
?>
--EXPECTF--
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
