<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Application;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;

/**
 * Marks the base classes of artisan commands, migrations and seeders as loaded from the command line only, which
 * Psalm applies to their subclasses: what they echo/print is not reported as TaintedHtml, as it goes to a terminal,
 * not an HTML response. Other sinks (SQL, shell, secrets) still apply.
 *
 * Not `$cli_only`, the storage form of `@psalm-cli-only`: it reports the code calling them as CliOnlyCall, but apps
 * configure commands and run seeders during HTTP requests on purpose.
 *
 * `routes/console.php`, which the console kernel alone loads, is marked too, so its closure commands may echo.
 * Matched by path, not by its `Artisan::command()` calls: a `routes/web.php` that registers a command would lose
 * its TaintedHtml.
 *
 * Known gap: a command run through `Artisan::call()` inside an HTTP request writes raw `echo` output into the
 * response. Commands print through `$this->info()` and friends (not an echo sink) in practice.
 */
final class CliOnlyConsoleCodeHandler implements
    AfterCodebasePopulatedInterface,
    BeforeFileAnalysisInterface
{
    private const CLI_ONLY_BASES = [
        Command::class,
        Migration::class,
        Seeder::class,
    ];

    /** Real path of the booted app's `routes/console.php`, null when it does not exist. */
    private static ?string $consoleRoutesFile = null;

    public static function init(Application $app): void
    {
        $path = \realpath($app->basePath('routes' . \DIRECTORY_SEPARATOR . 'console.php'));
        self::$consoleRoutesFile = $path === false ? null : $path;
    }

    public static function reset(): void
    {
        self::$consoleRoutesFile = null;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $classes = $event->getCodebase()->classlike_storage_provider;
        foreach (self::CLI_ONLY_BASES as $base) {
            if ($classes->has($base)) {
                $classes->get($base)->cli_only_loaded = true;
            }
        }
    }

    #[\Override]
    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        if ($event->getStatementsSource()->getFilePath() === self::$consoleRoutesFile) {
            $event->markFileAsCliOnly();
        }
    }
}
