<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Application;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Codebase;
use Psalm\Internal\Codebase\Scanner;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Handlers\Application\ContainerResolver;

/**
 * The bound-classes pass make()s every binding at plugin init, on every run. laravel/boost's singletons
 * do real work in their constructors (GuidelineAssist tokenises every file under app/), so the pass skips
 * the dev-tooling namespaces and still queues every other binding. See psalm/psalm-plugin-laravel#2240.
 */
#[CoversClass(ContainerResolver::class)]
final class ContainerResolverBoundClassesTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        ApplicationProvider::reset();
        ContainerResolver::reset();
    }

    #[\Override]
    protected function tearDown(): void
    {
        ApplicationProvider::reset();
        ContainerResolver::reset();
    }

    #[Test]
    public function skips_dev_tooling_bindings_and_queues_the_others(): void
    {
        ApplicationProvider::bootApp();
        $app = ApplicationProvider::getApp();

        $resolved = [];
        $app->singleton('Laravel\Boost\Install\GuidelineAssist', static function () use (&$resolved): \ArrayIterator {
            $resolved[] = 'boost';

            return new \ArrayIterator();
        });
        $app->singleton('plugin-test.service', static function () use (&$resolved): \SplObjectStorage {
            $resolved[] = 'service';

            return new \SplObjectStorage();
        });

        $codebase = $this->createCodebase();
        ContainerResolver::queueBoundClassesForScanning($codebase);
        // Psalm 6 has no Scanner::takeQueue().
        $queued = (new \ReflectionProperty(Scanner::class, 'classes_to_scan'))->getValue($codebase->scanner);
        $this->assertIsArray($queued);

        $this->assertSame(['service'], $resolved);
        $this->assertContains(\SplObjectStorage::class, $queued);
        $this->assertNotContains(\ArrayIterator::class, $queued);
    }

    private function createCodebase(): Codebase
    {
        $codebase = (new \ReflectionClass(Codebase::class))->newInstanceWithoutConstructor();
        $codebase->scanner = (new \ReflectionClass(Scanner::class))->newInstanceWithoutConstructor();

        return $codebase;
    }
}
