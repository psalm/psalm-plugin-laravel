<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

// Psalm changes into the directory of its config, so this suite
// analyses an application. Every other type-test suite boots the Testbench fallback.
return Application::configure(basePath: \dirname(__DIR__))
    ->withMiddleware()
    ->withExceptions()
    ->create();
