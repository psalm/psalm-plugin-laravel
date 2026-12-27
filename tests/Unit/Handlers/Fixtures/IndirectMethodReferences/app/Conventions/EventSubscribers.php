<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;

final class SubscribedEvent
{
    public string $title = '';
}

/** Its dispatcher parameter is all that tells it apart. */
final class PairListener
{
    public function __construct(private readonly InjectedIntoSubscriber $injected) {}

    public function subscribe(Dispatcher $dispatcher): void
    {
        $dispatcher->listen(SubscribedEvent::class, [self::class, 'onSaved']);
    }

    public function onSaved(SubscribedEvent $event): void
    {
        $this->touch($event->title);
    }

    public function neverCalled(): void {}

    private function touch(string $title): void
    {
        $this->injected->use($title);
    }
}

final class InjectedIntoSubscriber
{
    public function __construct() {}

    public function use(string $title): void
    {
        \assert($title !== '');
    }
}

/** No parameters: the name is all that tells it apart. */
final class MapSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onMapped'];
    }

    public function onMapped(): void {}
}

abstract class BaseListener
{
    public function subscribe(Dispatcher $dispatcher): void
    {
        $dispatcher->listen(SubscribedEvent::class, [static::class, 'onInheritedStatic']);
    }
}

final class InheritingListener extends BaseListener
{
    public function onInheritedStatic(): void {}
}

/** The documented parameter name is all that tells it apart. */
final class UntypedListener
{
    /** @param Dispatcher $events */
    public function subscribe($events): void
    {
        $events->listen(SubscribedEvent::class, [self::class, 'onUntypedName']);
    }

    public function onUntypedName(): void {}
}

final class RewrittenSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onBeforeRewrite'];
    }

    public function onBeforeRewrite(): void {}

    public function onAfterRewrite(): void {}
}

/** `subscribe()` of something else than events. */
final class Newsletter
{
    /** @return list<string> */
    public function subscribe(int $id): array
    {
        return $id > 0 ? ['onNewsletter'] : [];
    }

    public function onNewsletter(): void {}
}

/** Named by the string of an event service provider only. */
final class StringRegisteredSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onStringRegistered'];
    }

    public function onStringRegistered(): void {}
}

final class PlainStringSubscriber
{
    public function subscribe(): void {}
}

final class UnreferencedSubscriber
{
    public function subscribe(): void {}
}

final class SubscribingProvider extends EventServiceProvider
{
    protected $subscribe = ['IndirectMethodReferencesFixture\\Conventions\\StringRegisteredSubscriber'];
}

/** @return list<string> */
function consumeEventSubscribers(): array
{
    return [
        PairListener::class,
        MapSubscriber::class,
        InheritingListener::class,
        UntypedListener::class,
        RewrittenSubscriber::class,
        Newsletter::class,
        SubscribingProvider::class,
        PlainStringProvider::class,
    ];
}
