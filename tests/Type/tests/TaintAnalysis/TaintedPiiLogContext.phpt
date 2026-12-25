--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Log\Context\Repository;
use Illuminate\Log\Logger;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

/** @psalm-taint-source pii */
function contactEmail(): string
{
    return 'jane@example.com';
}

function logFacade(): void {
    Log::withContext(['email' => contactEmail()]);
    Log::shareContext(['email' => contactEmail()]);
}

function logInstances(Logger $logger, LogManager $manager): void {
    $logger->withContext(['email' => contactEmail()]);
    $manager->withContext(['email' => contactEmail()]);
    $manager->shareContext(['email' => contactEmail()]);
    logger()->withContext(['email' => contactEmail()]);
}

function contextFacade(): void {
    Context::add('email', contactEmail());
    Context::add(['email' => contactEmail()]);
    Context::addIf('email', contactEmail());
    Context::push('emails', 'other@example.com', contactEmail());
    Context::remember('email', contactEmail());
    Context::scope(static fn(): int => 1, ['email' => contactEmail()]);
}

function contextInstances(Repository $context): void {
    $context->add('email', contactEmail());
    context()->add('email', contactEmail());
    $context->scope(static fn(): int => 1, ['email' => contactEmail()]);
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
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
