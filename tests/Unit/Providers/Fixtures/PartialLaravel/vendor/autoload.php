<?php

declare(strict_types=1);

// The autoloader of this repository, which always has the whole framework, without the classes in HIDDEN_CLASSES.
/** @var \Composer\Autoload\ClassLoader $loader */
$loader = require \dirname((string) $_SERVER['argv'][0], 2) . '/autoload.php';
// Composer does not load a class that is mapped to `false`.
$loader->addClassMap(\array_fill_keys(\explode(',', (string) \getenv('HIDDEN_CLASSES')), false));

return $loader;
