<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use RelationLiveBuilderFixture\BuilderSwitch;

require_once __DIR__ . '/../app/Models.php';

$app = Application::configure(basePath: \dirname(__DIR__))->create();
$app->booted(BuilderSwitch::useCloningBuilder(...));

return $app;
