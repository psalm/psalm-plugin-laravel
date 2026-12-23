<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

// Psalm changes into the directory of its config, so a phpt whose --ARGS-- names this directory's psalm.xml
// analyses an application. Every other type-test config boots the Testbench fallback.
return Application::configure(basePath: \dirname(__DIR__))
    ->withMiddleware()
    ->withExceptions()
    ->create();
