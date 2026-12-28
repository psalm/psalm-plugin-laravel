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

/** Any class may have a public handle(). */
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
