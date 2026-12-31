<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Config;

use Psalm\Plugin\InitConfig;

/**
 * What a Laravel app or package needs in the config that `psalm --init` creates.
 *
 * @internal
 * @psalm-type ComposerJson = array{
 *     require?: array<string, string>,
 *     'require-dev'?: array<string, string>,
 *     autoload?: array{'psr-4'?: array<string, string|list<string>>},
 * }
 */
final class NewPsalmConfig
{
    /** Conventional Laravel app directories. Only added if present on disk. */
    public const APP_DIRS = ['app', 'bootstrap', 'config', 'database', 'lang', 'routes'];

    /** Conventional Laravel entry-point files. Only added if present on disk. */
    public const APP_FILES = ['public/index.php', 'artisan'];

    private const ISSUE_LEVELS = [
        // Design advice, not a bug: classes of an app are rarely final, and nobody extends them from outside.
        'ClassMustBeFinal' => 'info',

        // Laravel returns Stringable objects (Str::of(), HtmlString) that apps pass on as strings.
        'ImplicitToStringCast' => 'info',

        // Closures of routes, queries and collections rarely declare a return type, and Psalm infers it.
        'MissingClosureReturnType' => 'info',

        // Optional hints, which Psalm only gives with suggestPurityAnnotations="true".
        'MissingAbstractPureAnnotation' => 'info',
        'MissingImmutableAnnotation' => 'info',
        'MissingInterfaceImmutableAnnotation' => 'info',
        'MissingPureAnnotation' => 'info',

        // For apps that also run Larastan: it can't always infer a type that Psalm can, so it may need
        // the cast, the check or the @var that Psalm finds redundant.
        'RedundantCast' => 'info',
        'RedundantCondition' => 'info',
        'UnnecessaryVarAnnotation' => 'info',
    ];

    public static function configure(InitConfig $init): void
    {
        $composer = self::readComposerJson($init->projectDir);
        $isApp = \is_file($init->projectDir . '/artisan');
        if (!$isApp && !self::requiresLaravel($composer)) {
            return;
        }

        // Psalm lists the autoload directories only if the project has no src/.
        $init->addProjectFiles([...self::autoloadDirs($composer), ...self::APP_DIRS, ...self::APP_FILES]);
        if ($isApp) {
            $init->addIgnoreFiles(['bootstrap/cache', 'storage']);
        }

        foreach (self::ISSUE_LEVELS as $issue => $level) {
            $init->addIssueHandler($issue, $level);
        }

        $init->addForbiddenFunctions(['var_dump', 'dd']);
    }

    /**
     * @return ComposerJson
     */
    private static function readComposerJson(string $projectDir): array
    {
        $path = $projectDir . '/composer.json';
        /** @psalm-var ComposerJson|null $composer Composer validates these keys */
        $composer = \is_file($path) ? \json_decode((string) \file_get_contents($path), true) : null;

        return $composer ?? [];
    }

    /**
     * @param ComposerJson $composer
     * @psalm-pure
     */
    private static function requiresLaravel(array $composer): bool
    {
        foreach (\array_keys([...$composer['require'] ?? [], ...$composer['require-dev'] ?? []]) as $package) {
            if (\in_array($package, ['laravel/framework', 'orchestra/testbench', 'psalm/plugin-laravel'], true)
                || \str_starts_with($package, 'illuminate/')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param ComposerJson $composer
     * @return list<string>
     * @psalm-pure
     */
    private static function autoloadDirs(array $composer): array
    {
        $dirs = [];
        foreach ($composer['autoload']['psr-4'] ?? [] as $paths) {
            foreach ((array) $paths as $path) {
                $dir = \rtrim(\str_starts_with($path, './') ? \substr($path, 2) : $path, '/');
                if ($dir !== '' && $dir !== 'tests') {
                    $dirs[] = $dir;
                }
            }
        }

        return $dirs;
    }
}
