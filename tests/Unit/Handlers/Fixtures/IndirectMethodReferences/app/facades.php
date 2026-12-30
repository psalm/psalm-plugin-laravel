<?php

declare(strict_types=1);

use IndirectMethodReferencesFixture\Facades\BoundClock;
use IndirectMethodReferencesFixture\Facades\ChildClockFacade;
use IndirectMethodReferencesFixture\Facades\ClockFacade;
use IndirectMethodReferencesFixture\Facades\ContractClockFacade;
use IndirectMethodReferencesFixture\Facades\MagicClockFacade;
use IndirectMethodReferencesFixture\Facades\StringClock;
use IndirectMethodReferencesFixture\Facades\StringClockFacade;
use IndirectMethodReferencesFixture\Facades\TaggedClockFacade;

final class ClockCaller
{
    public function liveMethod(): string
    {
        return ClockFacade::fromLiveMethod();
    }

    public function deadMethod(): string
    {
        return ClockFacade::fromDeadMethod();
    }
}

/** @return list<mixed> */
function callFacades(ClockCaller $caller): array
{
    ClockFacade::dropped();
    ClockFacade::droppedOnce();

    return [
        $caller->liveMethod(),
        ClockFacade::current(),
        ClockFacade::droppedOnce(),
        ClockFacade::declaredByFacade(),
        TaggedClockFacade::current(),
        ChildClockFacade::fromChildFacade(),
        StringClockFacade::current(),
        ContractClockFacade::current(),
        MagicClockFacade::anything(),
        // Named as by a service provider: Psalm checks the methods of a used class only.
        StringClock::class,
        BoundClock::class,
    ];
}
