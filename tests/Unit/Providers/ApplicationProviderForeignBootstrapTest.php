<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Providers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Bootstrap\TestbenchMissingException;

#[CoversClass(ApplicationProvider::class)]
final class ApplicationProviderForeignBootstrapTest extends TestCase
{
    /** Slim and others use the same path. A setup error, so the user is not asked to report it. */
    #[Test]
    public function a_bootstrap_file_of_another_framework_is_a_setup_error(): void
    {
        $cwd = (string) \getcwd();
        $root = \sys_get_temp_dir() . '/' . \uniqid('psalm-laravel-foreign-', true);
        \mkdir($root . '/bootstrap', recursive: true);
        \file_put_contents($root . '/bootstrap/app.php', <<<'PHP'
            <?php
            return new class {
                public function __construct() { set_exception_handler([$this, 'handle']); }
                private function handle(Throwable $throwable): void {}
            };
            PHP);

        ApplicationProvider::reset();
        \chdir($root);
        $outerHandler = $this->exceptionHandler();
        $handler = static fn(): null => null;
        \set_exception_handler($handler);

        try {
            ApplicationProvider::bootApp();
            $this->fail('Expected a setup error');
        } catch (TestbenchMissingException $testbenchMissingException) {
            $this->assertStringContainsString(
                '/bootstrap/app.php does not return a Laravel application',
                $testbenchMissingException->getMessage(),
            );
            // Laravel's own handler, for one, ends a later crash of Psalm with exit code 0.
            $this->assertSame($handler, $this->exceptionHandler(), 'the handler of Psalm is current again');
        } finally {
            \restore_exception_handler();
            \chdir($cwd);
            ApplicationProvider::reset();
            \unlink($root . '/bootstrap/app.php');
            \rmdir($root . '/bootstrap');
            \rmdir($root);
        }

        $this->assertSame($outerHandler, $this->exceptionHandler(), 'the boot leaves no handler behind');
    }

    private function exceptionHandler(): ?callable
    {
        $handler = \set_exception_handler(null);
        \restore_exception_handler();

        return $handler;
    }
}
