<?php

declare(strict_types=1);

use IndirectMethodReferencesFixture\Container\BoundConcrete;
use IndirectMethodReferencesFixture\Container\BoundContract;
use IndirectMethodReferencesFixture\Container\FacadeBoundConcrete;
use IndirectMethodReferencesFixture\Container\FacadeBoundContract;
use Orchestra\Testbench\Foundation\Application;

// The Testbench app that analysis of a package falls back to, plus the bindings of a service provider.
$app = Application::create();
$app->bind(BoundContract::class, BoundConcrete::class);
$app->bind(FacadeBoundContract::class, FacadeBoundConcrete::class);

$app->make('config')->set('view.paths', [\dirname(__DIR__) . '/resources/views']);

return $app;
