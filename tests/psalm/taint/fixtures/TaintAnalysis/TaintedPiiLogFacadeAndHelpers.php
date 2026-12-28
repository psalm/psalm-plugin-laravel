<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Support\Facades\Log;

/** @psalm-taint-source pii */
function personalData(): string
{
    return 'jane@example.com';
}

function logFacadeMessage(): void {
    Log::info('Login of ' . personalData()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function logFacadeContext(): void {
    Log::warning('Login', ['email' => personalData()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function logFacadeLevel(): void {
    Log::log('debug', personalData()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function loggerHelperMessage(): void {
    logger(personalData()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

/** @psalm-taint-source pii */
function maybePersonalData(): ?string
{
    return null;
}

function loggerHelperNullableMessage(): void {
    logger(maybePersonalData()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function loggerHelperContext(): void {
    logger('Login', ['email' => personalData()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function infoHelperMessage(): void {
    info(personalData()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function infoHelperContext(): void {
    info('Login', ['email' => personalData()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}
?>
