<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Events `dispatch()` runs `new static()` in the event's own scope, so a private constructor is valid.
 * The public handle() is no entry point: an event is not a bus job, so it stays reportable.
 */
final class PrivateConstructorEvent
{
    use Dispatchable;

    private function __construct(private readonly string $payload) {}

    public function handle(): void
    {
        \assert($this->payload !== '');
    }

    /** @return list<string> */
    public function broadcastOn(): array
    {
        return [];
    }

    /** Without ShouldBroadcast Laravel never reads it. */
    public function broadcastAs(): string
    {
        return 'private';
    }
}

final class BroadcastedEvent implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(private readonly string $readByPayload) {}

    /** @return list<string> */
    public function broadcastOn(): array
    {
        return [];
    }

    public function broadcastAs(): string
    {
        return 'broadcasted';
    }

    /** @return array<string, string> */
    public function broadcastWith(): array
    {
        return ['payload' => $this->readByPayload];
    }

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastWhen(): bool
    {
        return true;
    }

    /** @return list<string> */
    public function broadcastConnections(): array
    {
        return ['reverb'];
    }

    public function shouldBroadcastNow(): bool
    {
        return false;
    }
}

final class ImmediateEvent implements ShouldBroadcastNow
{
    /** @return list<string> */
    public function broadcastOn(): array
    {
        return [];
    }

    public function broadcastAs(): string
    {
        return 'immediate';
    }

    /** @return array<string, string> */
    public function broadcastWith(): array
    {
        return [];
    }
}
