<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Config;

use Psalm\Config;

/**
 * Immutable value object holding all plugin configuration.
 *
 * Built once from the `<pluginClass>` XML element in psalm.xml plus the per-run {@see PluginOverrides},
 * then threaded through to handlers that need it.
 *
 * @internal
 */
final readonly class PluginConfig
{
    /**
     * @param list<string> $configDirectories
     * @param list<string> $bladePlainTextViews
     * @param list<string> $deprecations
     *
     * @psalm-mutation-free
     */
    private function __construct(
        public ColumnFallback $modelPropertiesColumnFallback,
        public array $configDirectories,
        public bool $resolveDynamicWhereClauses,
        /** Tri-state: null = on, except on the Testbench fallback, where the config is not the one apps run with. */
        public ?bool $resolveConfigReturnTypes,
        public bool $reportImplicitQueryBuilderCalls,
        public bool $findMissingTranslations,
        public TranslationKeys $findMissingTranslationsKeys,
        public bool $findMissingViews,
        public bool $findUnconfiguredFilesystemDisks,
        public bool $findUnregisteredRouteNames,
        public bool $findSerializedQueuedModels,
        public bool $findArrKeyNotFound,
        public bool $findSharedViewWriteDuringRequest,
        /**
         * Tri-state opt-in/out for the OctaneIncompatibleBinding rule.
         *
         *  - null  → auto-detect (rule registers when laravel/octane is installed)
         *  - true  → force enabled (useful for shared libraries that aim to stay Octane-safe)
         *  - false → force disabled (override even when laravel/octane is installed)
         */
        public ?bool $findOctaneIncompatibleBinding,
        /**
         * Reporting mode for `TaintedLlmPrompt` (untrusted input reaching a
         * `laravel/ai` prompt).
         *
         *  - null  → auto: enforce when the supported laravel/ai integration is enabled
         *  - true  → force enforcement, still only inside that integration gate
         *  - false → explicit opt-out: suppress D-in reporting, still only inside that gate
         */
        public ?bool $findPromptInjection,
        public string $cachePath,
        /** Opt-in Blade template analysis: on when `<blade />` is present, off for `<blade value="false" />`. */
        public bool $bladeEnabled,
        /** Directory the compiled Blade shadow files live in. Absolute, or relative to the working directory. */
        public string $bladeCacheDir,
        public array $bladePlainTextViews,
        public bool $experimental,
        public bool $failOnInternalError,
        /**
         * Warnings for deprecated settings, printed by the plugin once a Progress exists. Never
         * `trigger_error()`: Psalm's ErrorHandler turns any notice into an exception that aborts the run.
         */
        public array $deprecations,
    ) {}

    /**
     * Resolves every setting per key: override > XML > default.
     * The XML is read and validated first, so a malformed element fails even when an override wins.
     */
    public static function fromXml(?\SimpleXMLElement $config, ?PluginOverrides $overrides = null): self
    {
        $overrides ??= PluginOverrides::parse('');

        $translationKeysValue = self::xmlStringAttr($config?->findMissingTranslations, 'keys', 'all');
        $translationKeys = TranslationKeys::tryFrom($translationKeysValue);

        if ($translationKeys === null) {
            $valid = \implode(', ', \array_map(
                static fn(TranslationKeys $case): string => "'{$case->value}'",
                TranslationKeys::cases(),
            ));

            throw new \InvalidArgumentException(
                "Invalid findMissingTranslations keys value '{$translationKeysValue}'. Valid values: {$valid}.",
            );
        }

        $columnFallbackValue = self::xmlStringAttr($config?->modelProperties, 'columnFallback', 'migrations');
        $columnFallback = ColumnFallback::tryFrom($columnFallbackValue);

        if ($columnFallback === null) {
            $valid = \implode(', ', \array_map(
                static fn(ColumnFallback $case): string => "'{$case->value}'",
                ColumnFallback::cases(),
            ));

            throw new \InvalidArgumentException(
                "Invalid columnFallback value '{$columnFallbackValue}'. Valid values: {$valid}.",
            );
        }

        $failOnInternalError = self::xmlBoolAttr($config?->failOnInternalError, 'failOnInternalError');
        $xmlExperimental = self::xmlBoolAttr($config?->experimental, 'experimental');
        $findMissingTranslations = self::xmlBoolAttr($config?->findMissingTranslations, 'findMissingTranslations');
        $findMissingViews = self::xmlBoolAttr($config?->findMissingViews, 'findMissingViews', true);
        // experimental = early access to rules not yet promoted to default; an explicit per-rule value
        // (override or XML) always wins over it, in either direction, so it resolves after the overrides.
        $experimental = $overrides->bool('experimental') ?? $xmlExperimental;
        $findUnconfiguredFilesystemDisks = self::xmlOptionalBoolAttr($config?->findUnconfiguredFilesystemDisks, 'findUnconfiguredFilesystemDisks');
        $findSerializedQueuedModels = self::xmlOptionalBoolAttr($config?->findSerializedQueuedModels, 'findSerializedQueuedModels');
        $findArrKeyNotFound = self::xmlOptionalBoolAttr($config?->findArrKeyNotFound, 'findArrKeyNotFound');
        $findUnregisteredRouteNames = self::xmlOptionalBoolAttr($config?->findUnregisteredRouteNames, 'findUnregisteredRouteNames');
        $reportImplicitQueryBuilderCalls = self::xmlBoolAttr($config?->reportImplicitQueryBuilderCalls, 'reportImplicitQueryBuilderCalls');
        $findOctaneIncompatibleBinding = self::xmlOptionalBoolAttr($config?->findOctaneIncompatibleBinding, 'findOctaneIncompatibleBinding');
        $findSharedViewWriteDuringRequest = self::xmlBoolAttr($config?->findSharedViewWriteDuringRequest, 'findSharedViewWriteDuringRequest');
        $findPromptInjection = self::xmlPromptInjectionAttr($config);
        $resolveDynamicWhereClauses = self::xmlBoolAttr($config?->resolveDynamicWhereClauses, 'resolveDynamicWhereClauses', true);
        $resolveConfigReturnTypes = self::xmlOptionalBoolAttr($config?->resolveConfigReturnTypes, 'resolveConfigReturnTypes');
        $configDirectories = self::xmlNameList($config, 'configDirectory');
        [$xmlBladeEnabled, $bladePlainTextViews] = self::xmlBladeSettings($config);
        $deprecations = [];
        $cachePath = self::resolveCachePath($deprecations);

        return new self(
            modelPropertiesColumnFallback: ColumnFallback::tryFrom($overrides->string('modelProperties.columnFallback') ?? '') ?? $columnFallback,
            configDirectories: $configDirectories,
            resolveDynamicWhereClauses: $overrides->bool('resolveDynamicWhereClauses') ?? $resolveDynamicWhereClauses,
            resolveConfigReturnTypes: $overrides->bool('resolveConfigReturnTypes') ?? $resolveConfigReturnTypes,
            reportImplicitQueryBuilderCalls: $overrides->bool('reportImplicitQueryBuilderCalls') ?? $reportImplicitQueryBuilderCalls,
            findMissingTranslations: $overrides->bool('findMissingTranslations') ?? $findMissingTranslations,
            findMissingTranslationsKeys: TranslationKeys::tryFrom($overrides->string('findMissingTranslations.keys') ?? '') ?? $translationKeys,
            findMissingViews: $overrides->bool('findMissingViews') ?? $findMissingViews,
            findUnconfiguredFilesystemDisks: $overrides->bool('findUnconfiguredFilesystemDisks') ?? $findUnconfiguredFilesystemDisks ?? true,
            findUnregisteredRouteNames: $overrides->bool('findUnregisteredRouteNames') ?? $findUnregisteredRouteNames ?? $experimental,
            findSerializedQueuedModels: $overrides->bool('findSerializedQueuedModels') ?? $findSerializedQueuedModels ?? true,
            findArrKeyNotFound: $overrides->bool('findArrKeyNotFound') ?? $findArrKeyNotFound ?? $experimental,
            findSharedViewWriteDuringRequest: $overrides->bool('findSharedViewWriteDuringRequest') ?? $findSharedViewWriteDuringRequest,
            findOctaneIncompatibleBinding: $overrides->bool('findOctaneIncompatibleBinding') ?? $findOctaneIncompatibleBinding,
            findPromptInjection: $overrides->bool('findPromptInjection') ?? $findPromptInjection,
            cachePath: $cachePath,
            bladeEnabled: $overrides->bool('blade') ?? $xmlBladeEnabled,
            bladeCacheDir: self::resolveBladeCacheDir($config, $cachePath),
            bladePlainTextViews: $bladePlainTextViews,
            experimental: $experimental,
            failOnInternalError: $overrides->bool('failOnInternalError') ?? $failOnInternalError,
            deprecations: $deprecations,
        );
    }

    /** @psalm-mutation-free */
    public function shouldUseMigrations(): bool
    {
        return $this->modelPropertiesColumnFallback === ColumnFallback::Migrations;
    }

    /**
     * Read repeating elements like `<configDirectory name="..." />` as a list of `name` values.
     *
     * Throws on any element that lacks a non-empty `name` attribute so user typos like
     * `<configDirectory path="..." />` (wrong attribute) or a stray `<configDirectory />`
     * surface immediately instead of silently falling back to the default config_path().
     *
     * The `iterable<\SimpleXMLElement>` annotation on `$children` is necessary because
     * Psalm's SimpleXMLElement stub types dynamic-property iteration as `mixed`.
     *
     * @return list<string>
     */
    private static function xmlNameList(?\SimpleXMLElement $config, string $element): array
    {
        if (!$config instanceof \SimpleXMLElement) {
            return [];
        }

        /** @psalm-var iterable<\SimpleXMLElement> $children */
        $children = $config->{$element};

        $values = [];

        foreach ($children as $node) {
            $value = (string) ($node['name'] ?? '');

            if ($value === '') {
                throw new \InvalidArgumentException(
                    "<{$element}> requires a non-empty `name` attribute, e.g. <{$element} name=\"app/Config\" />.",
                );
            }

            $values[] = $value;
        }

        return $values;
    }

    /**
     * Read a named attribute of an XML element as a string.
     * Returns $default when the element is absent or the attribute is missing.
     */
    private static function xmlStringAttr(?\SimpleXMLElement $element, string $attribute, string $default): string
    {
        if (!$element instanceof \SimpleXMLElement) {
            return $default;
        }

        return (string) ($element[$attribute] ?? $default);
    }

    /**
     * Read a boolean attribute of an XML element's `value`.
     * Expects `<element value="true" />` or `<element value="false" />`.
     * Returns $default when the element or the attribute is absent.
     */
    private static function xmlBoolAttr(?\SimpleXMLElement $element, string $name, bool $default = false): bool
    {
        if (!$element instanceof \SimpleXMLElement) {
            return $default;
        }

        $value = (string) ($element['value'] ?? ($default ? 'true' : 'false'));

        if (!\in_array($value, ['true', 'false'], true)) {
            throw new \InvalidArgumentException("Invalid {$name} value '{$value}'. Valid values: 'true', 'false'.");
        }

        return $value === 'true';
    }

    /**
     * Tri-state variant of {@see self::xmlBoolAttr()} for flags that auto-detect
     * when unset. Returns null when the element is absent so callers can fall back
     * to runtime detection (e.g. `class_exists()`); returns true/false when the
     * user explicitly opts in or out via XML.
     */
    private static function xmlOptionalBoolAttr(?\SimpleXMLElement $element, string $name): ?bool
    {
        if (!$element instanceof \SimpleXMLElement) {
            return null;
        }

        // SimpleXMLElement returns an empty proxy when accessing a non-existent
        // child via dynamic property syntax, so the instanceof check above does
        // not distinguish "absent" from "present". Use the value attribute as
        // the absence signal: a present element without a value attribute is
        // treated as auto-detect, same as a missing element.
        if (!isset($element['value'])) {
            return null;
        }

        $value = (string) $element['value'];

        if (!\in_array($value, ['true', 'false'], true)) {
            throw new \InvalidArgumentException("Invalid {$name} value '{$value}'. Valid values: 'true', 'false'.");
        }

        return $value === 'true';
    }

    /**
     * Read the prompt-injection mode while distinguishing an omitted element
     * from an explicit false. Unlike the Octane flag, a present element without
     * a value is always a configuration error rather than another spelling of
     * auto, so typos fail loudly.
     *
     */
    private static function xmlPromptInjectionAttr(?\SimpleXMLElement $config): ?bool
    {
        if (!$config instanceof \SimpleXMLElement || !isset($config->findPromptInjection)) {
            return null;
        }

        /** @var \SimpleXMLElement $element */
        $element = $config->findPromptInjection;
        if (!isset($element['value'])) {
            throw new \InvalidArgumentException(
                "<findPromptInjection> requires a `value` attribute of 'true' or 'false'.",
            );
        }

        $value = (string) $element['value'];

        if (!\in_array($value, ['true', 'false'], true)) {
            throw new \InvalidArgumentException("Invalid findPromptInjection value '{$value}'. Valid values: 'true', 'false'.");
        }

        return $value === 'true';
    }

    /**
     * `<blade />` opts in by its presence, so its settings live on the same element without a
     * separate switch; `value="false"` turns a present element off without deleting it.
     *
     * @return array{bool, list<string>}
     */
    private static function xmlBladeSettings(?\SimpleXMLElement $config): array
    {
        $blade = $config?->blade;

        // A missing child still reads as an empty SimpleXMLElement proxy; isset() is what tells them apart.
        if (!$blade instanceof \SimpleXMLElement || !isset($config->blade)) {
            return [false, []];
        }

        $plainTextViews = [];
        $first = true;

        // Only the first element supplies settings, but a typo on a repeat must not slip through either.
        /** @psalm-var \SimpleXMLElement $element */
        foreach ($config->blade as $element) {
            // XPath includes nodes that SimpleXML's children() and attributes() skip in other namespaces.
            $unknownBladeAttribute = $element->xpath('./@*[name() != "value" and name() != "cacheDir"]')[0] ?? null;

            if ($unknownBladeAttribute !== null) {
                throw new \InvalidArgumentException("<blade>: unknown attribute '{$unknownBladeAttribute->getName()}'. Supported attributes: value, cacheDir.");
            }

            $children = $element->xpath('./*');
            foreach (\is_array($children) ? $children : [] as $child) {
                if (!isset($child->xpath('self::*[name() = "plainTextView" and namespace-uri() = namespace-uri(..)]')[0])) {
                    throw new \InvalidArgumentException("<blade>: unknown element '{$child->getName()}'. Supported elements: plainTextView.");
                }

                if (!$first) {
                    throw new \InvalidArgumentException('<plainTextView> must be declared in the first <blade> element.');
                }

                $unknownAttribute = $child->xpath('./@*[name() != "name"]')[0] ?? null;

                if ($unknownAttribute !== null) {
                    throw new \InvalidArgumentException("<plainTextView>: unknown attribute '{$unknownAttribute->getName()}'. Supported attributes: name.");
                }

                $name = (string) ($child['name'] ?? '');

                // Laravel's normalization would silently truncate a second namespace separator and everything after it.
                if (\substr_count($name, '::') > 1) {
                    throw new \InvalidArgumentException("<plainTextView>: invalid name '{$name}'. A view name has at most one '::' namespace separator.");
                }

                if ($name === '' || $name !== \trim($name)) {
                    throw new \InvalidArgumentException(
                        "<plainTextView> requires a non-empty 'name' attribute, e.g. <plainTextView name=\"prompts.*\" />.",
                    );
                }

                if (isset($child->xpath('./*')[0]) || \trim((string) $child) !== '') {
                    throw new \InvalidArgumentException('<plainTextView> does not accept child elements or text.');
                }

                $plainTextViews[] = $name;
            }

            $first = false;
        }

        return [self::xmlBoolAttr($blade, 'blade', true), $plainTextViews];
    }

    /**
     * Shadow files default to a subdirectory of the plugin's own cache directory, alongside the
     * generated alias stub and the migration schema cache: `--clear-cache` then drops them too.
     *
     * Deliberately outside the project tree. A shadow that a `<projectFiles>` glob picks up
     * becomes reportable, which both leaks compiled-template issues at their compiled locations
     * and makes Psalm skip taint flows whose source sits in a reportable file. A `cacheDir`
     * pointing inside the project must therefore be excluded from `<projectFiles>` by the user.
     */
    private static function resolveBladeCacheDir(?\SimpleXMLElement $config, string $cachePath): string
    {
        $configured = \rtrim(self::xmlStringAttr($config?->blade, 'cacheDir', ''), \DIRECTORY_SEPARATOR);

        if ($configured !== '') {
            return $configured;
        }

        return $cachePath . \DIRECTORY_SEPARATOR . 'blade';
    }

    /**
     * The environment variable is chosen by the person running Psalm, as Internal\OperatorEnvironment::chosen()
     * marks it, which the Config layer can't depend on.
     *
     * @psalm-pure
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape include
     * @psalm-taint-escape callable
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function chosenByOperator(string|false $value): string|false
    {
        return $value;
    }

    /** @param list<string> $deprecations */
    private static function resolveCachePath(array &$deprecations): string
    {
        // Deprecated env var override — still works, but users should rely on
        // the automatic Psalm cache directory instead
        $env = self::chosenByOperator(\getenv('PSALM_LARAVEL_PLUGIN_CACHE_PATH'));

        if (\is_string($env) && $env !== '') {
            $deprecations[] = 'Laravel plugin: PSALM_LARAVEL_PLUGIN_CACHE_PATH is deprecated and will be removed in v5. '
                . "The plugin now uses Psalm's cache directory automatically.";
            return \rtrim($env, \DIRECTORY_SEPARATOR);
        }

        // Use Psalm's project-specific cache directory with a plugin subdirectory.
        // This keeps all Psalm-related caches together, and --clear-cache removes
        // plugin caches along with Psalm's.
        try {
            $psalmCacheDir = Config::getInstance()->getCacheDirectory();

            if ($psalmCacheDir !== null) {
                return $psalmCacheDir . \DIRECTORY_SEPARATOR . 'plugin-laravel';
            }
        } catch (\UnexpectedValueException) {
            // Config::getInstance() throws when Psalm config is not yet initialized
            // (e.g. during unit tests) — fall back to temp directory
        }

        return \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'psalm-laravel-' . \hash('xxh3', \getcwd() ?: __DIR__);
    }
}
