<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Facades;

use Illuminate\Support\Facades\Facade;

final class ClockFacade extends Facade
{
    public static function declaredByFacade(): string
    {
        return 'facade';
    }

    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return Clock::class;
    }
}

/**
 * @method static string current()
 * @method static string fromChildFacade()
 */
class TaggedClockFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return TaggedClock::class;
    }
}

final class ChildClockFacade extends TaggedClockFacade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return ChildClock::class;
    }
}

final class StringClockFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return 'fixture.clock';
    }
}

final class ContractClockFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return ClockContract::class;
    }
}

final class MagicClockFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return MagicClock::class;
    }
}
