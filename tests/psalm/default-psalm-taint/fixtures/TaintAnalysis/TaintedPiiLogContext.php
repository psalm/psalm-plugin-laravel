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
    Log::withContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Log::shareContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function logInstances(Logger $logger, LogManager $manager): void {
    $logger->withContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    $manager->withContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    $manager->shareContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    logger()->withContext(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function contextFacade(): void {
    Context::add('email', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Context::add(['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Context::addIf('email', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Context::push('emails', 'other@example.com', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Context::remember('email', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    Context::scope(static fn(): int => 1, ['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function contextInstances(Repository $context): void {
    $context->add('email', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    context()->add('email', contactEmail()); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    $context->scope(static fn(): int => 1, ['email' => contactEmail()]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}
?>
