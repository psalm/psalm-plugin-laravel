<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Bootstrap;

/**
 * There is no Laravel application to boot: laravel/framework is not installed, or the project has no
 * `bootstrap/app.php` and Orchestra Testbench, the fallback for Laravel packages, is not installed.
 *
 * @internal
 */
final class TestbenchMissingException extends \RuntimeException {}
