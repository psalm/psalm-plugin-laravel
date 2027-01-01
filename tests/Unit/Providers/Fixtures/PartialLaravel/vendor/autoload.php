<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Symfony\Component\HttpKernel\HttpKernelInterface;

// The autoloader of this repository, which always has the whole framework, without the classes in HIDDEN_CLASSES.
/** @var \Composer\Autoload\ClassLoader $loader */
$loader = require \dirname((string) $_SERVER['argv'][0], 2) . '/autoload.php';
// Composer does not load a class that is mapped to `false`.
$classMap = \array_fill_keys(\explode(',', (string) \getenv('HIDDEN_CLASSES')), false);

if (isset($classMap[HttpKernelInterface::class])) {
    // Like laravel-zero/foundation, whose application does not implement the interface.
    $source = (string) \file_get_contents((string) $loader->findFile(Application::class));
    $classMap[Application::class] = __DIR__ . '/Application.php';
    \file_put_contents($classMap[Application::class], \str_replace(', HttpKernelInterface', '', $source));
}

if (isset($classMap[Application::class]) && $classMap[Application::class] === false) {
    // Without the framework any version of illuminate/database can be installed: 10 has no flushState().
    require_once __DIR__ . '/Factory.php';
}

$loader->addClassMap($classMap);

return $loader;
