<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

final class ListenedEvent
{
    public string $name = 'event';
}

final class PlainListener
{
    public bool $afterCommit = true;

    /** Laravel reads it for ShouldQueue only. */
    public string $queue = 'listeners';

    public function __construct(private readonly InjectedIntoListener $readByHandle) {}

    public function handle(ListenedEvent $event): bool
    {
        return $this->readByHandle->accepts($event);
    }

    public function unusedListenerHelper(): void {}
}

final class InjectedIntoListener
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }

    public function accepts(ListenedEvent $event): bool
    {
        return $event->name !== '';
    }
}

final class ListenerWithQueueName implements ShouldQueue
{
    public string $queue = 'listeners';

    public function handle(ListenedEvent $event): void
    {
        \assert($event->name !== '');
    }
}

/** The bus reads $queue for ShouldQueue only. */
final class SyncJobWithQueueName
{
    use Dispatchable;

    public string $queue = 'jobs';

    public function handle(): void {}
}

/** Registered by Event::listen() only: no parameter is named $event. */
final class ListenerWithoutEventName
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}

final class UnregisteredListener
{
    public function handle(ListenedEvent $event): void
    {
        \assert($event->name !== '');
    }
}

/** Registered through `$listen` of ListeningProvider only. */
final class PropertyRegisteredListener
{
    public function __construct(private readonly InjectedIntoPropertyListener $readByHandle) {}

    public function handle(ListenedEvent $payload): void
    {
        $this->calledByHandle($payload);
    }

    private function calledByHandle(ListenedEvent $payload): void
    {
        $this->readByHandle->accept($payload);
    }
}

final class InjectedIntoPropertyListener
{
    public function __construct() {}

    public function accept(ListenedEvent $event): void
    {
        \assert($event->name !== '');
    }
}

/** Registered as `[self::class, 'other']`, so handle() is never called. */
final class CallableRegisteredListener
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }

    public function other(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}

/** Registered by a provider's boot(), with reordered named arguments. */
final class NamedArgumentListener
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}

/** Listed in the `$listen` property of a class that is no EventServiceProvider. */
final class ListenerOfPlainProperty
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}

/** Passed to a `listen()` that is not of the Event facade. */
final class ListenerOfOtherListen
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}

/** Registered in a method that never runs. */
final class DeadCodeRegisteredListener
{
    public function handle(ListenedEvent $payload): void
    {
        \assert($payload->name !== '');
    }
}
