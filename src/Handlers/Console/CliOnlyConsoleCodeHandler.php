<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Console;

use Illuminate\Foundation\Application;
use Psalm\Internal\MethodIdentifier;
use Psalm\Issue\CliOnlyCall;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Plugin\EventHandler\Event\BeforeFileAnalysisEvent;
use Psalm\Storage\ClassLikeStorage;

/**
 * Marks artisan commands, migrations and seeders `@psalm-cli-only`, so what they echo/print is not reported
 * as TaintedHtml: it goes to a terminal, not an HTML response. Other sinks (SQL, shell, secrets) still apply.
 * Psalm reads the flag only from the analyzed class, never from its ancestors, hence the mark on every subclass.
 *
 * The mark is about output only: apps configure commands and run seeders during HTTP requests on purpose, so a
 * CliOnlyCall that only this mark causes is dropped, while one for code the user marked stays. Psalm names the
 * callee only in the issue message, so it is read from there.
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
    BeforeAddIssueInterface,
    BeforeFileAnalysisInterface
{
    private const CLI_ONLY_BASES = [
        'illuminate\\console\\command' => true,
        'illuminate\\database\\migrations\\migration' => true,
        'illuminate\\database\\seeder' => true,
    ];

    /** Tells a mark of this handler from a `@psalm-cli-only` of the user. */
    private const MARKED = 'laravel_cli_only';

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
        foreach ($event->getCodebase()->classlike_storage_provider::getAll() as $storage) {
            if (!$storage->cli_only && \array_intersect_key($storage->parent_classes, self::CLI_ONLY_BASES) !== []) {
                $storage->cli_only = true;
                $storage->custom_metadata[self::MARKED] = true;
            }
        }
    }

    /** @psalm-capabilities read-props */
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();

        if (
            !$issue instanceof CliOnlyCall
            || \preg_match('/^The (?:class|method) ([^\s:]+)(?:::([^\s(]+)\(\))? only runs /', $issue->message, $match) !== 1
        ) {
            return null;
        }

        // a class message is also how Psalm reports `new` of a class whose constructor the user marked
        $codebase = $event->getCodebase();
        $methodId = new MethodIdentifier($match[1], \strtolower($match[2] ?? '__construct'));
        $declaringId = $codebase->methods->getDeclaringMethodId($methodId);
        $appearingId = $codebase->methods->getAppearingMethodId($methodId);
        $classes = $codebase->classlike_storage_provider;
        $owner = $appearingId instanceof MethodIdentifier ? $classes->get($appearingId->fq_class_name) : null;

        // the user marked the method or the class it appears in
        if (
            ($declaringId instanceof MethodIdentifier && $codebase->methods->getStorage($declaringId)->cli_only)
            || ($owner instanceof ClassLikeStorage && $owner->cli_only && !isset($owner->custom_metadata[self::MARKED]))
        ) {
            return null;
        }

        $callee = isset($match[2]) ? $owner : $classes->get($match[1]);

        return isset($callee->custom_metadata[self::MARKED]) ? false : null;
    }

    #[\Override]
    public static function beforeAnalyzeFile(BeforeFileAnalysisEvent $event): void
    {
        if ($event->getStatementsSource()->getFilePath() === self::$consoleRoutesFile) {
            $event->markFileAsCliOnly();
        }
    }
}
