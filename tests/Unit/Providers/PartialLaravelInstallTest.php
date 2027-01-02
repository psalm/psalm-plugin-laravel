<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Providers;

use Illuminate\Database\Schema\Builder;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Plugin;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Process\Process;
use Tests\Psalm\LaravelPlugin\Unit\Concerns\CopiesFixtureDirectories;

/**
 * Projects that have only a part of laravel/framework. Only a subprocess can start without classes that PHPUnit's
 * own process has loaded.
 */
#[CoversClass(ApplicationProvider::class)]
#[CoversClass(Plugin::class)]
#[Group('subprocess')]
final class PartialLaravelInstallTest extends TestCase
{
    use CopiesFixtureDirectories;

    private const FIXTURE = __DIR__ . '/Fixtures/PartialLaravel';

    private ?string $copy = null;

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->copy !== null) {
            $this->removeDirectory($this->copy);
        }
    }

    /** illuminate/* packages only, Lumen, or laravel/framework declared but not installed. */
    #[Test]
    public function without_the_application_class_the_plugin_is_disabled_and_psalm_still_analyzes_the_project(): void
    {
        [$issues, $stderr] = $this->analyzeWithout(Application::class, AliasLoader::class, Facade::class);

        $this->assertSame(['UndefinedClass', 'UnanalyzedCode'], $issues, $stderr);
        $this->assertStringContainsString('composer install', $stderr);
        $this->assertStringContainsString('psalm.github.io/psalm-plugin-laravel/illuminate-components', $stderr);
        $this->assertStringContainsString('Laravel plugin has been disabled for this run', $stderr);
        $this->assertStringNotContainsString('github.com/psalm/psalm-plugin-laravel/issues', $stderr);
        // Without the framework the file may belong to another one.
        $this->assertStringNotContainsString('bootstrap/app.php included', $stderr);
    }

    /** Laravel Zero boots an application, but illuminate/database is optional there and symfony/http-kernel absent. */
    #[Test]
    public function without_the_database_and_http_components_the_plugin_stays_enabled(): void
    {
        [$issues, $stderr] = $this->analyzeWithout(Builder::class, HttpKernelInterface::class);

        $this->assertSame(['InvalidArgument'], $issues, $stderr);
        $this->assertStringContainsString('bootstrap/app.php included', $stderr);
        $this->assertStringNotContainsString('disabled for this run', $stderr);
    }

    /**
     * @param class-string ...$hiddenClasses
     * @return array{list<string>, string} issue types and STDERR
     */
    private function analyzeWithout(string ...$hiddenClasses): array
    {
        // A private copy: the booted app writes bootstrap/cache/.
        $this->copy = self::FIXTURE . '/.copy-' . (int) \getmypid() . '-' . \bin2hex(\random_bytes(4));
        $this->copyDirectory(self::FIXTURE, $this->copy);

        $process = new Process(
            [\PHP_BINARY, \dirname(__DIR__, 3) . '/vendor/bin/psalm', '--no-cache', '--threads=1', '--no-progress', '--output-format=json'],
            $this->copy,
            ['HIDDEN_CLASSES' => \implode(',', $hiddenClasses)],
        );
        $process->setTimeout(300);
        $process->run();

        $stderr = $process->getErrorOutput();
        $this->assertJson($process->getOutput(), $stderr);

        /** @var list<array{type: string}> $report */
        $report = \json_decode($process->getOutput(), true, 512, \JSON_THROW_ON_ERROR);

        return [\array_column($report, 'type'), $stderr];
    }
}
