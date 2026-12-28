<?php declare(strict_types=1);

use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Event;
use function Psalm\Testing\assertType;

// With halting (until(), or dispatch() with $halt = true) the dispatcher returns the first
// non-null listener response as is, so the result is mixed rather than Laravel's array|null.
// Without halting the concrete dispatcher returns the list of responses, or null for
// deferred/after-commit events; the contract and the (fakeable) facade only promise array|null.

function halting(Dispatcher $dispatcher, DispatcherContract $contract): void
{
    $until = $dispatcher->until('event'); // error: MixedAssignment "Unable to determine the type that $until is being assigned to"
    assertType('mixed', $until);

    $halted = $dispatcher->dispatch('event', [], true); // error: MixedAssignment "Unable to determine the type that $halted is being assigned to"
    assertType('mixed', $halted);

    $contractHalted = $contract->dispatch('event', [], true); // error: MixedAssignment "Unable to determine the type that $contractHalted is being assigned to"
    assertType('mixed', $contractHalted);

    $facadeUntil = Event::until('event'); // error: MixedAssignment "Unable to determine the type that $facadeUntil is being assigned to"
    assertType('mixed', $facadeUntil);

    $facadeHalted = Event::dispatch('event', [], true); // error: MixedAssignment "Unable to determine the type that $facadeHalted is being assigned to"
    assertType('mixed', $facadeHalted);

    echo \count([$until, $halted, $contractHalted, $facadeUntil, $facadeHalted]);
}

function collecting(Dispatcher $dispatcher, DispatcherContract $contract): void
{
    $responses = $dispatcher->dispatch('event');
    assertType('list<mixed>|null', $responses);

    $contractResponses = $contract->dispatch('event');
    assertType('array<array-key, mixed>|null', $contractResponses);

    $facadeResponses = Event::dispatch('event');
    assertType('array<array-key, mixed>|null', $facadeResponses);

    echo \count([$responses, $contractResponses, $facadeResponses]);
}
?>
