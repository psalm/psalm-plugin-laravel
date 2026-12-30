<?php

declare(strict_types=1);

use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Illuminate\Support\Facades\Event;
use IndirectMethodReferencesFixture\Conventions\CallableRegisteredListener;
use IndirectMethodReferencesFixture\Conventions\DeadCodeRegisteredListener;
use IndirectMethodReferencesFixture\Conventions\ListenedEvent;
use IndirectMethodReferencesFixture\Conventions\ListenerOfOtherListen;
use IndirectMethodReferencesFixture\Conventions\ListenerOfPlainProperty;
use IndirectMethodReferencesFixture\Conventions\ListenerWithoutEventName;
use IndirectMethodReferencesFixture\Conventions\ListenerWithQueueName;
use IndirectMethodReferencesFixture\Conventions\NamedArgumentListener;
use IndirectMethodReferencesFixture\Conventions\PropertyRegisteredListener;
use IndirectMethodReferencesFixture\Conventions\SyncJobWithQueueName;

Event::listen(ListenedEvent::class, ListenerWithQueueName::class);
Event::listen(ListenedEvent::class, ListenerWithoutEventName::class);
Event::listen(ListenedEvent::class, [CallableRegisteredListener::class, 'other']);

SyncJobWithQueueName::dispatchSync();

final class ListeningProvider extends EventServiceProvider
{
    protected $listen = [ListenedEvent::class => [PropertyRegisteredListener::class]];

    #[\Override]
    public function boot(): void
    {
        Event::listen(listener: NamedArgumentListener::class, events: ListenedEvent::class);
    }
}

app()->register(ListeningProvider::class);

/** Nothing here registers a listener that Laravel runs. */
final class NotRegistering
{
    /** @var array<class-string, list<class-string>> */
    public array $listen = [ListenedEvent::class => [ListenerOfPlainProperty::class]];

    public static function listen(string $event, string $listener): void {}

    public function neverCalled(): void
    {
        Event::listen(ListenedEvent::class, DeadCodeRegisteredListener::class);
    }
}

NotRegistering::listen(ListenedEvent::class, ListenerOfOtherListen::class);
