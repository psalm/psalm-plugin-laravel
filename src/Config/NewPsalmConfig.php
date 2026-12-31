<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Config;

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

    private const IGNORED_DIRS = ['bootstrap/cache', 'storage'];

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

    public static function configure(\SimpleXMLElement $psalmXml, string $projectDir): void
    {
        if (!\is_file($projectDir . '/artisan')) {
            return; // a package, or not a Laravel project: Psalm's defaults fit
        }

        $psalmXml['findUnusedCode'] = 'false';
        $psalmXml['ensureOverrideAttribute'] = 'false';

        $projectFiles = self::child($psalmXml, 'projectFiles');
        self::addNamed($projectFiles, 'directory', \array_filter(self::APP_DIRS, static fn(string $dir): bool => \is_dir($projectDir . '/' . $dir)));
        self::addNamed($projectFiles, 'file', \array_filter(self::APP_FILES, static fn(string $file): bool => \is_file($projectDir . '/' . $file)));

        $ignoreFiles = self::child($projectFiles, 'ignoreFiles');
        $ignoreFiles['allowMissingFiles'] = 'true';
        self::addNamed($ignoreFiles, 'directory', self::IGNORED_DIRS);

        $issueHandlers = self::child($psalmXml, 'issueHandlers');
        foreach (self::ISSUE_LEVELS as $issue => $level) {
            $handler = self::child($issueHandlers, $issue);
            if (!isset($handler['errorLevel'])) {
                $handler->addAttribute('errorLevel', $level);
            }
        }

        self::addNamed(self::child($psalmXml, 'forbiddenFunctions'), 'function', ['var_dump', 'dd']);
    }

    /** The first child with this name, which is created if there is none. */
    private static function child(\SimpleXMLElement $parent, string $name): \SimpleXMLElement
    {
        return $parent->xpath('*[local-name()="' . $name . '"]')[0]
            ?? $parent->addChild($name)
            ?? throw new \LogicException(\sprintf('Cannot add <%s>', $name));
    }

    /**
     * @param array<string> $names
     */
    private static function addNamed(\SimpleXMLElement $section, string $element, array $names): void
    {
        $listed = \array_map(\strval(...), $section->xpath('*[local-name()="' . $element . '"]/@name') ?: []);
        foreach (\array_diff($names, $listed) as $name) {
            $section->addChild($element)?->addAttribute('name', $name);
        }
    }
}
