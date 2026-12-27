<?php

declare(strict_types=1);

// Blade compiles `<x-alert>` only when class_exists() finds `App\View\Components\Alert`.
\spl_autoload_register(static function (string $class): void {
    $file = \dirname(__DIR__) . '/app/' . \str_replace('\\', '/', \substr($class, 4)) . '.php';

    if (\str_starts_with($class, 'App\\') && \is_file($file)) {
        require_once $file;
    }
});
