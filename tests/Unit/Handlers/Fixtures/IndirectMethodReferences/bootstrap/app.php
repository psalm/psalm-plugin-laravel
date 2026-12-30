<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Container\BoundConcrete;
use IndirectMethodReferencesFixture\Container\BoundContract;
use IndirectMethodReferencesFixture\Container\FacadeBoundConcrete;
use IndirectMethodReferencesFixture\Container\FacadeBoundContract;
use IndirectMethodReferencesFixture\Facades\BoundClock;
use IndirectMethodReferencesFixture\Facades\ClockContract;
use IndirectMethodReferencesFixture\Facades\StringClock;
use Orchestra\Testbench\Foundation\Application;

// The Testbench app that analysis of a package falls back to, plus the bindings of a service provider.
$app = Application::create();
$app->bind(BoundContract::class, BoundConcrete::class);
$app->bind(FacadeBoundContract::class, FacadeBoundConcrete::class);
$app->bind(ClockContract::class, BoundClock::class);
$app->bind('fixture.clock', StringClock::class);

$app->make('config')->set('view.paths', [\dirname(__DIR__) . '/resources/views']);

// The models are not in `App\Models`. A resolver may also know no factory for a model.
Factory::guessFactoryNamesUsing(static fn(string $model): ?string => \str_contains($model, '\\Models\\Blog\\')
    ? null
    : \str_replace('\\Models\\', '\\Factories\\', $model) . 'Factory');

return $app;
