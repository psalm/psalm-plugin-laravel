<?php

declare(strict_types=1);

use Illuminate\Contracts\Foundation\Application;
use IndirectMethodReferencesFixture\Container\BoundConcrete;
use IndirectMethodReferencesFixture\Container\ContainerCaller;
use IndirectMethodReferencesFixture\Container\FacadeBoundConcrete;
use IndirectMethodReferencesFixture\Container\OnlyMentioned;
use IndirectMethodReferencesFixture\Container\ResolvedAsStaticChild;
use IndirectMethodReferencesFixture\Container\ResolvedAtTopLevel;
use IndirectMethodReferencesFixture\Container\ResolvedByDeadMethod;
use IndirectMethodReferencesFixture\Container\ResolvedInDeadClosure;
use IndirectMethodReferencesFixture\Container\ResolvedInFunction;
use IndirectMethodReferencesFixture\Container\ResolvedInTopLevelClosure;

function resolveInFunction(): mixed
{
    return app(ResolvedInFunction::class);
}

/** @return list<mixed> */
function callContainer(ContainerCaller $caller, Application $app): array
{
    return [
        $caller->helpers(),
        $caller->container($app),
        $caller->facade(),
        $caller->closures(),
        $caller->inaccessibleConstructors(),
        ResolvedAsStaticChild::make(),
        // These mentions keep the class alive, not its constructor.
        OnlyMentioned::class,
        BoundConcrete::class,
        FacadeBoundConcrete::class,
        ResolvedByDeadMethod::class,
        ResolvedInDeadClosure::class,
    ];
}

return [
    app(ResolvedAtTopLevel::class),
    static fn(): ResolvedInTopLevelClosure => app(ResolvedInTopLevelClosure::class),
];
