<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Facades;

final class ClockDependency
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class Clock
{
    public function __construct(private readonly ClockDependency $dependency) {}

    public function current(): string
    {
        return $this->dependency::class;
    }

    public function fromLiveMethod(): string
    {
        return 'live';
    }

    public function fromDeadMethod(): string
    {
        return 'dead';
    }

    public function dropped(): string
    {
        return 'dropped';
    }

    public function droppedOnce(): string
    {
        return 'used by the other call';
    }

    /** ClockFacade declares this name itself, so the call never gets here. */
    public function declaredByFacade(): string
    {
        return 'service';
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}

final class TaggedClock
{
    public function current(): string
    {
        return 'tagged';
    }

    public function fromChildFacade(): string
    {
        return 'the child facade has another service';
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}

final class ChildClock
{
    public function fromChildFacade(): string
    {
        return 'child';
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}

final class StringClock
{
    public function current(): string
    {
        return 'string';
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}

interface ClockContract
{
    public function current(): string;
}

final class BoundClock implements ClockContract
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }

    #[\Override]
    public function current(): string
    {
        return 'bound';
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}

final class MagicClock
{
    /** @param list<mixed> $arguments */
    public function __call(string $name, array $arguments): string
    {
        return $name . \count($arguments);
    }

    public function neverCalled(): string
    {
        return 'never';
    }
}
