<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Illuminate\Support\ServiceProvider;

final class SubscribedEvent
{
    public string $title = '';
}

final class PairSubscriber
{
    public function __construct(private readonly InjectedIntoSubscriber $injected) {}

    public function subscribe(Dispatcher $dispatcher, NotInjectedIntoSubscribe $_notInjected): void
    {
        $dispatcher->listen(SubscribedEvent::class, [self::class, 'onSaved']);
        $dispatcher->listen(SubscribedEvent::class, [PairSubscriber::class, 'onNamedByClass']);
        $dispatcher->listen(SubscribedEvent::class, [ElsewhereHandler::class, 'onElsewhere']);
    }

    public function onSaved(SubscribedEvent $event): void
    {
        $this->touch($event->title);
    }

    public function onNamedByClass(): void
    {
        $this->injected->use();
    }

    public function neverCalled(): void {}

    private function touch(string $title): void
    {
        \assert($title !== '');
    }
}

final class InjectedIntoSubscriber
{
    public function __construct() {}

    public function use(): void {}
}

final class NotInjectedIntoSubscribe
{
    public function __construct() {}
}

final class ElsewhereHandler
{
    public function __construct() {}

    public function onElsewhere(): void {}
}

final class MapSubscriber
{
    /** @return array<class-string, string|list<string>> */
    public function subscribe(Dispatcher $dispatcher): array
    {
        $dispatcher->listen(SubscribedEvent::class, static function (): array {
            return ['x' => 'namedInClosure'];
        });

        return [
            SubscribedEvent::class => 'onMapped',
            \stdClass::class => ['onFirstListed', 'onSecondListed', 'privateMapped'],
            \Countable::class => 'onStopping',
        ];
    }

    public function onMapped(SubscribedEvent $_event): void {}

    public function onFirstListed(): void {}

    public function onSecondListed(): void {}

    public function onStopping(): bool
    {
        return false;
    }

    public function namedInClosure(): void {}

    private function privateMapped(): void {}
}

class BaseSubscriber
{
    public function subscribe(Dispatcher $dispatcher): void
    {
        $dispatcher->listen(SubscribedEvent::class, [static::class, 'onInheritedStatic']);
        $dispatcher->listen(SubscribedEvent::class, [self::class, 'onParentSelf']);
        $dispatcher->listen(SubscribedEvent::class, [self::class, 'onlyOnChild']);
    }

    public function onParentSelf(): void {}
}

final class InheritingSubscriber extends BaseSubscriber
{
    public function onInheritedStatic(): void {}

    public function onlyOnChild(): void {}
}

final class StringRegisteredSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onStringRegistered'];
    }

    public function onStringRegistered(): void {}
}

final class ListedSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onListed'];
    }

    public function onListed(): void {}
}

final class StringListedSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onStringListed'];
    }

    public function onStringListed(): void {}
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

final class GlobalAliasSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onGlobalAlias'];
    }

    public function onGlobalAlias(): void {}
}

/** Two keyed entries are a map, not a `[class, method]` pair. */
final class KeyedMapSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => KeyedPairHandler::class, \Countable::class => 'onKeyed'];
    }

    public function onKeyed(): void {}
}

final class KeyedPairHandler
{
    public function onKeyed(): void {}
}

final class UnregisteredSubscriber
{
    public function subscribe(Dispatcher $dispatcher): void
    {
        $dispatcher->listen(SubscribedEvent::class, [self::class, 'onUnregistered']);
    }

    public function onUnregistered(): void {}
}

final class OwnBusSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onOwnBus'];
    }

    public function onOwnBus(): void {}
}

final class ProviderlessSubscriber
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [SubscribedEvent::class => 'onProviderless'];
    }

    public function onProviderless(): void {}
}

/** Its `subscribe()` is not the facade's. */
final class OwnBus
{
    public static function subscribe(string $subscriber): void
    {
        \assert($subscriber !== '');
    }
}

final class SubscribingProvider extends EventServiceProvider
{
    protected $subscribe = [
        ListedSubscriber::class,
        'IndirectMethodReferencesFixture\\Conventions\\StringListedSubscriber',
    ];
}

/** `$subscribe` means nothing to this parent. */
final class NotAnEventProvider extends ServiceProvider
{
    /** @var list<class-string> */
    protected array $subscribe = [ProviderlessSubscriber::class];
}

/** @return list<string> */
function consumeEventSubscribers(): array
{
    return [
        SubscribingProvider::class,
        NotAnEventProvider::class,
        UnregisteredSubscriber::class,
    ];
}
