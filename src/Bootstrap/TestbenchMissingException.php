<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Bootstrap;

/**
 * There is no Laravel application to boot: its class is not installed, `bootstrap/app.php` returns something else, or
 * the project has no such file and Orchestra Testbench, the fallback for Laravel packages, is not installed.
 *
 * @internal
 */
final class TestbenchMissingException extends \RuntimeException {}
