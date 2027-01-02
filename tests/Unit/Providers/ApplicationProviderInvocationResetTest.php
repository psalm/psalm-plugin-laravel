<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Providers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Codebase;
use Psalm\Internal\Codebase\ClassLikes;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\CastResolver;
use Symfony\Component\Process\Process;

#[CoversClass(ApplicationProvider::class)]
final class ApplicationProviderInvocationResetTest extends TestCase
{
    #[Test]
    public function reset_forces_the_next_invocation_to_boot_a_fresh_application(): void
    {
        ApplicationProvider::reset();
        ApplicationProvider::bootApp();
        $first = ApplicationProvider::getApp();
        $oldAlias = 'PsalmLaravelPluginOldInvocationAlias' . \str_replace('.', '', \uniqid('', true));
        $loader = \Illuminate\Foundation\AliasLoader::getInstance();
        $loader->alias($oldAlias, \stdClass::class);
        $loader->register();

        ApplicationProvider::reset();

        $this->assertNull(\Illuminate\Support\Facades\Facade::getFacadeApplication());
        $this->assertNotSame($first, \Illuminate\Container\Container::getInstance());
        $this->assertArrayNotHasKey($oldAlias, \Illuminate\Foundation\AliasLoader::getInstance()->getAliases());
        $this->assertFalse(\class_exists($oldAlias));

        ApplicationProvider::bootApp();

        $this->assertNotSame($first, ApplicationProvider::getApp());
    }

    /** It runs outside the error handling of the plugin, where loading a class of an incomplete install crashes Psalm. */
    #[Test]
    #[Group('subprocess')]
    public function the_first_reset_loads_no_class_of_laravel_and_keeps_the_container_of_the_project(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            Psalm\LaravelPlugin\Bootstrap\ApplicationProvider::reset();
            Psalm\LaravelPlugin\Handlers\Eloquent\FactoryModelBindingHandler::reset();
            echo implode(', ', array_filter([
                Illuminate\Database\Eloquent\Factories\Factory::class,
                Illuminate\Support\Facades\Facade::class,
                Illuminate\Foundation\AliasLoader::class,
                Illuminate\Container\Container::class,
                Illuminate\Support\DateFactory::class,
            ], static fn(string $class): bool => class_exists($class, false)));

            // Lumen, for one, has its own application class.
            Illuminate\Container\Container::setInstance($container = new Illuminate\Container\Container());
            Psalm\LaravelPlugin\Bootstrap\ApplicationProvider::reset();
            echo Illuminate\Container\Container::getInstance() === $container ? '' : 'container lost';
            PHP;
        $process = new Process([\PHP_BINARY, '-r', $script, \dirname(__DIR__, 3) . '/vendor/autoload.php']);
        $process->mustRun();

        $this->assertSame('', $process->getOutput());
    }

    #[Test]
    public function reset_forgets_the_previous_applications_date_class(): void
    {
        $codebase = (new \ReflectionClass(Codebase::class))->newInstanceWithoutConstructor();
        $codebase->classlike_storage_provider = new ClassLikeStorageProvider();
        $codebase->classlikes = (new \ReflectionClass(ClassLikes::class))->newInstanceWithoutConstructor();

        try {
            // `Date::use()` state is a process static: the next invocation's casts must not inherit it.
            \Illuminate\Support\DateFactory::use(\Carbon\CarbonImmutable::class);

            ApplicationProvider::reset();

            $this->assertSame(
                \Illuminate\Support\Carbon::class,
                CastResolver::resolve($codebase, 'datetime', nullable: false)->getId(),
            );
        } finally {
            \Illuminate\Support\DateFactory::useDefault();
        }
    }
}
