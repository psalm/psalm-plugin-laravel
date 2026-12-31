<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Config;

use Psalm\Plugin\InitConfig;

/**
 * What a Laravel app needs in the config that `psalm --init` creates.
 *
 * `psalm-laravel init` writes the same settings from its own template.
 *
 * @internal
 */
final class NewPsalmConfig
{
    /** Conventional Laravel app directories. Only added if present on disk. */
    public const APP_DIRS = ['app', 'bootstrap', 'config', 'database', 'lang', 'routes'];

    /** Conventional Laravel entry-point files. Only added if present on disk. */
    public const APP_FILES = ['public/index.php', 'artisan'];

    private const ISSUE_LEVELS = [
        'ClassMustBeFinal' => 'info',
        'ImplicitToStringCast' => 'info',
        'MissingAbstractPureAnnotation' => 'info',
        'MissingClosureReturnType' => 'info',
        'MissingImmutableAnnotation' => 'info',
        'MissingInterfaceImmutableAnnotation' => 'info',
        'MissingOverrideAttribute' => 'info',
        'MissingPureAnnotation' => 'info',
        'RedundantCast' => 'info',
        'RedundantCondition' => 'info',
        'UnnecessaryVarAnnotation' => 'suppress',
    ];

    public static function configure(InitConfig $init): void
    {
        if (!\is_file($init->projectDir . '/artisan')) {
            return; // a package, or not a Laravel project: Psalm's defaults fit
        }

        $init->set('findUnusedCode', false);
        $init->set('ensureOverrideAttribute', false);
        $init->addProjectFiles([...self::APP_DIRS, ...self::APP_FILES]);
        $init->addIgnoreFiles(['bootstrap/cache', 'storage']);
        foreach (self::ISSUE_LEVELS as $issue => $level) {
            $init->addIssueHandler($issue, $level);
        }

        $init->addForbiddenFunctions(['var_dump', 'dd']);
    }
}
