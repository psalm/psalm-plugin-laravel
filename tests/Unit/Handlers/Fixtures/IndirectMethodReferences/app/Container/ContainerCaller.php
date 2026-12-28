<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Container;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\App;

final class ContainerCaller
{
    /** @return list<mixed> */
    public function helpers(): array
    {
        return [app(ResolvedByApp::class), resolve(ResolvedByResolve::class), app(BoundContract::class)];
    }

    /** @return list<mixed> */
    public function container(Application $app): array
    {
        return [
            $app->make(ResolvedByMake::class),
            $app->makeWith(ResolvedByMakeWith::class, []),
            $app->get(ResolvedByGet::class),
            $app->bound(OnlyPassedToBound::class),
        ];
    }

    /** @return list<mixed> */
    public function facade(): array
    {
        return [
            App::make(ResolvedByFacadeMake::class),
            App::makeWith(ResolvedByFacadeMakeWith::class, []),
            App::get(ResolvedByFacadeGet::class),
            App::make(FacadeBoundContract::class),
        ];
    }

    /** @return list<\Closure> */
    public function closures(): array
    {
        return [
            static function (): ResolvedInClosure {
                return app(ResolvedInClosure::class);
            },
            static fn(): ResolvedInArrowFunction => app(ResolvedInArrowFunction::class),
        ];
    }

    /** @return list<mixed> */
    public function inaccessibleConstructors(): array
    {
        return [app(PrivateConstructorService::class), app(ProtectedConstructorService::class)];
    }

    /** @return list<mixed> */
    public function deadCaller(): array
    {
        return [app(ResolvedByDeadMethod::class), static fn(): mixed => app(ResolvedInDeadClosure::class)];
    }
}
