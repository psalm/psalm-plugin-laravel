<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Internal;

use Composer\InstalledVersions;
use Psalm\LaravelPlugin\Config\PluginConfig;

/** @internal */
final class IssueUrlGenerator
{
    public static function generate(\Throwable $throwable, PluginConfig $pluginConfig): string
    {
        // `context` is the id of the "Additional context" textarea in .github/ISSUE_TEMPLATE/bug_report.yml:
        // issue forms ignore a `body` query parameter and prefill fields by id.
        return \sprintf(
            'https://github.com/psalm/psalm-plugin-laravel/issues/new?template=bug_report.yml&title=%s&context=%s',
            \urlencode('Plugin initialization error: ' . self::sanitizeTitle($throwable->getMessage())),
            \urlencode(self::buildBody($throwable, $pluginConfig)),
        );
    }

    /**
     * Strip noisy, environment-specific fragments from the raw throwable message so the
     * GitHub issue title stays short and free of private filesystem paths.
     *
     * @psalm-pure
     */
    private static function sanitizeTitle(string $message): string
    {
        // Drop the "for command with CLI args \"...\"" suffix Psalm appends to wrapped PHP errors.
        $message = (string) \preg_replace('/\s+for command with CLI args\s+".*$/s', '', $message);

        // Drop " in /absolute/path/to/file.php:123" fragments that leak the reporter's filesystem.
        // Non-greedy match (`.+?`) instead of `\S+` so Windows paths containing spaces
        // (e.g. "C:\Users\John Doe\file.php:12") are also handled.
        $message = (string) \preg_replace('/\s+in\s+.+?\.php:\d+/u', '', $message);

        // Strip a leading "PHP (Fatal error|Error|Warning|Notice): " prefix that duplicates context.
        $message = (string) \preg_replace('/^PHP\s+(?:Fatal\s+error|Error|Warning|Notice):\s+/i', '', $message);

        return \trim($message);
    }

    private static function buildBody(\Throwable $throwable, PluginConfig $pluginConfig): string
    {
        $versions = self::collectVersions();
        $trace = self::sanitizeTrace($throwable->__toString());

        $body = '';

        if ($versions !== []) {
            $body .= "**Versions:**\n";
            foreach ($versions as $package => $version) {
                $body .= "- {$package}: {$version}\n";
            }

            $body .= "\n";
        }

        $body .= "**Plugin configuration:**\n";
        foreach (self::pluginConfigLines($pluginConfig) as $line) {
            $body .= "{$line}\n";
        }

        $body .= "\n";

        return $body . "```\n{$trace}\n```";
    }

    /**
     * Serialise PluginConfig's public fields into human-readable bullet lines.
     *
     * cachePath passes through sanitizeCachePath() rather than the trace sanitizer
     * because typical cache paths (e.g. "/Users/alice/.psalm-cache/plugin-laravel",
     * "/var/folders/…/T/psalm-laravel-…") don't contain a "vendor/" or "src/"
     * segment, so sanitizeTrace() would leave them untouched and leak the user's
     * home directory into the bug-report body.
     *
     * @return list<string>
     */
    private static function pluginConfigLines(PluginConfig $pluginConfig): array
    {
        return [
            "- modelPropertiesColumnFallback: {$pluginConfig->modelPropertiesColumnFallback->value}",
            '- resolveDynamicWhereClauses: ' . self::formatBool($pluginConfig->resolveDynamicWhereClauses),
            '- resolveConfigReturnTypes: ' . self::formatNullableBool($pluginConfig->resolveConfigReturnTypes),
            '- reportImplicitQueryBuilderCalls: ' . self::formatBool($pluginConfig->reportImplicitQueryBuilderCalls),
            '- findMissingTranslations: ' . self::formatBool($pluginConfig->findMissingTranslations),
            "- findMissingTranslationsKeys: {$pluginConfig->findMissingTranslationsKeys->value}",
            '- findMissingViews: ' . self::formatBool($pluginConfig->findMissingViews),
            '- findUnconfiguredFilesystemDisks: ' . self::formatBool($pluginConfig->findUnconfiguredFilesystemDisks),
            '- findUnregisteredRouteNames: ' . self::formatBool($pluginConfig->findUnregisteredRouteNames),
            '- findSerializedQueuedModels: ' . self::formatBool($pluginConfig->findSerializedQueuedModels),
            '- findArrKeyNotFound: ' . self::formatBool($pluginConfig->findArrKeyNotFound),
            '- findSharedViewWriteDuringRequest: ' . self::formatBool($pluginConfig->findSharedViewWriteDuringRequest),
            '- findOctaneIncompatibleBinding: ' . self::formatOctaneFlag($pluginConfig->findOctaneIncompatibleBinding),
            '- findPromptInjection: ' . self::formatNullableBool($pluginConfig->findPromptInjection),
            '- laravelAiIntegrationGate: ' . LaravelAiIntegration::diagnostic(),
            '- bladeEnabled: ' . self::formatBool($pluginConfig->bladeEnabled),
            '- cachePath: ' . self::sanitizeCachePath($pluginConfig->cachePath),
            '- bladeCacheDir: ' . self::sanitizeCachePath($pluginConfig->bladeCacheDir),
            // Selectors may contain private template names.
            '- bladePlainTextViews: ' . \count($pluginConfig->bladePlainTextViews),
            '- experimental: ' . self::formatBool($pluginConfig->experimental),
            '- failOnInternalError: ' . self::formatBool($pluginConfig->failOnInternalError),
            '- configDirectories: ' . self::formatConfigDirectories($pluginConfig->configDirectories),
            // A count, not the messages: the full text would bloat the length-capped issue URL.
            '- deprecations: ' . \count($pluginConfig->deprecations),
        ];
    }

    /**
     * Render configDirectories for the bug-report body.
     *
     * Empty rendering is `[] (default: config_path())` to make triage unambiguous —
     * an empty list in PluginConfig means "user did not opt in via XML, plugin used
     * the booted app's config_path() at runtime".
     *
     * Each non-empty entry is anonymised the same way as $cachePath so a misconfigured
     * config directory does not leak the user's home directory or absolute paths.
     *
     * @param list<string> $values
     */
    private static function formatConfigDirectories(array $values): string
    {
        if ($values === []) {
            return '[] (default: config_path())';
        }

        return '[' . \implode(', ', \array_map(self::sanitizeCachePath(...), $values)) . ']';
    }

    /** @psalm-pure */
    private static function formatBool(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    /** @psalm-pure */
    private static function formatNullableBool(?bool $value): string
    {
        return $value === null ? 'auto' : self::formatBool($value);
    }

    /**
     * Render the tri-state findOctaneIncompatibleBinding flag for the bug-report body.
     *
     * Plain `auto` is ambiguous for triagers because it does not say whether the
     * handler actually ran on this project. We resolve `null` (the auto-detect
     * sentinel) the same way Plugin::registerHandlers() does, and surface the
     * resolution alongside the user's intent.
     */
    private static function formatOctaneFlag(?bool $configured): string
    {
        if ($configured !== null) {
            return self::formatBool($configured);
        }

        $octaneInstalled = \class_exists('Laravel\\Octane\\Octane');

        return 'auto (laravel/octane installed: ' . self::formatBool($octaneInstalled) . ')';
    }

    /**
     * Anonymise an absolute cache path so the bug-report body doesn't leak the
     * reporter's home directory or username.
     *
     * First-match wins, in order of specificity:
     *   1. under getcwd()              → "./<rest>"
     *   2. under sys_get_temp_dir()    → "<tmp>/<rest>"
     *   3. under $HOME / $USERPROFILE  → "~/<rest>"
     *   4. otherwise fall back to sanitizeTrace(), which handles vendor/src
     *      segments for the uncommon case where cache sits inside a checkout.
     *
     * Not marked @psalm-pure — getenv/getcwd/sys_get_temp_dir are impure.
     */
    private static function sanitizeCachePath(string $path): string
    {
        $prefixes = [];

        $cwd = \getcwd();
        if (\is_string($cwd)) {
            $prefixes[] = ['.', $cwd];
        }

        $tmp = \sys_get_temp_dir();
        if ($tmp !== '') {
            $prefixes[] = ['<tmp>', $tmp];
        }

        foreach (['HOME', 'USERPROFILE'] as $var) {
            $home = \getenv($var);
            if (\is_string($home) && $home !== '') {
                $prefixes[] = ['~', $home];
                break;
            }
        }

        foreach ($prefixes as [$replacement, $prefix]) {
            if ($path === $prefix) {
                return $replacement;
            }

            $prefixWithSep = \rtrim($prefix, \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR;
            if (\str_starts_with($path, $prefixWithSep)) {
                return $replacement . \DIRECTORY_SEPARATOR . \substr($path, \strlen($prefixWithSep));
            }
        }

        return self::sanitizeTrace($path);
    }

    /**
     * Remove absolute paths from the trace to avoid leaking private filesystem info.
     * Keeps only the path relative to the project/vendor root.
     *
     * e.g. "/home/user/project/vendor/psalm/..." → "vendor/psalm/..."
     *      "/home/user/project/src/Plugin.php"   → "src/Plugin.php"
     *
     * Runs two passes — vendor first, then src — instead of one alternation. On a
     * checkout like "/Users/alice/src/project/vendor/laravel/framework/src/..." the
     * single-regex alternation `(vendor/|src/)` would stop at the *first* `src/` in
     * the absolute prefix and leak "project/vendor/...". Splitting into two passes
     * lets the vendor pass consume the whole absolute prefix up to `vendor/`, and
     * the subsequent src pass only fires when no `vendor/` segment exists.
     *
     * The middle segment is **greedy**, so each pass prefers the LAST `vendor/` or
     * `src/` segment in an absolute path. That matters for paths like
     * "/Users/alice/src/project/src/Plugin.php" (no vendor, `src/` twice): a
     * non-greedy middle would match the first `src/` and leak "project/src/…",
     * whereas the greedy middle collapses the whole prefix down to `src/Plugin.php`.
     * Vendor paths containing an inner `src/` (e.g. "vendor/laravel/framework/src/…")
     * are still safe because the src pass's lookbehind requires a boundary before
     * the leading path separator — and once vendor has been collapsed, nothing in
     * the relative "vendor/.../src/..." path is preceded by one.
     *
     * Each path prefix is anchored to a safe boundary (start-of-line, whitespace, or
     * one of the quote/paren characters that PHP stack traces use around stringified
     * arguments, e.g. `#0 /path/File.php(79): Foo->bar('/dev/some/path', 79)`).
     *
     * @psalm-pure
     */
    private static function sanitizeTrace(string $trace): string
    {
        $boundary = '(?<=\s|^|\'|"|\()';

        // Path-separator character class. `[\\\\/]` in this single-quoted PHP string
        // becomes the two-char PCRE pattern `[\\/]`, which matches one backslash OR
        // one forward slash. Writing `[\\/]` in the source would instead produce the
        // PCRE pattern `[\/]` — that only matches `/` and silently skips Windows
        // backslash paths, so the extra escaping is load-bearing.
        $sep = '[\\\\/]';

        // Vendor pass: collapses any absolute prefix up to "vendor/".
        $trace = (string) \preg_replace(
            '#' . $boundary . '[A-Za-z]?:?' . $sep . '(?:[^\s:()]*' . $sep . ')?(vendor' . $sep . ')#u',
            '$1',
            $trace,
        );

        // Src pass: collapses any absolute prefix up to "src/".
        // Won't re-match an already-relativised "vendor/.../src/..." because the
        // lookbehind requires a safe boundary before the leading path separator.
        return (string) \preg_replace(
            '#' . $boundary . '[A-Za-z]?:?' . $sep . '(?:[^\s:()]*' . $sep . ')?(src' . $sep . ')#u',
            '$1',
            $trace,
        );
    }

    /** @return array<string, string> */
    private static function collectVersions(): array
    {
        $versions = [];

        $packages = [
            'psalm/plugin-laravel' => 'psalm/plugin-laravel',
            'vimeo/psalm' => 'vimeo/psalm',
            'laravel/framework' => 'laravel/framework',
            'orchestra/testbench-core' => 'orchestra/testbench-core',
        ];

        foreach ($packages as $label => $package) {
            try {
                $version = InstalledVersions::getPrettyVersion($package);
                if ($version !== null) {
                    $versions[$label] = $version;
                }
            } catch (\OutOfBoundsException) {
                // Package not installed
            }
        }

        return $versions;
    }
}
