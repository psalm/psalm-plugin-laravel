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
        \file_put_contents($root . '/bootstrap/app.php', '<?php return new ArrayObject();');

        ApplicationProvider::reset();
        \chdir($root);

        try {
            $this->expectException(TestbenchMissingException::class);
            $this->expectExceptionMessage('/bootstrap/app.php does not return a Laravel application');

            ApplicationProvider::bootApp();
        } finally {
            \chdir($cwd);
            ApplicationProvider::reset();
            \unlink($root . '/bootstrap/app.php');
            \rmdir($root . '/bootstrap');
            \rmdir($root);
        }
    }
}
