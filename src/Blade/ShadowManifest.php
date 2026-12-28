<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use Illuminate\Foundation\Application;
use Psalm\LaravelPlugin\Internal\PluginBuildId;

/**
 * Tracks compiled shadow files on disk against a fingerprint of the Blade
 * source that produced them, so an unchanged template can skip recompiling.
 *
 * The source fingerprint, which also names the shadow file, never covers compiled output:
 * directives such as `@once` mint a fresh UUID on every compile, so two compiles of the SAME
 * source are never byte-identical — only the source and the compiler inputs are stable.
 *
 * Separately, each entry records a hash of Blade's output and one of the shadow bytes written, for
 * an environment whose compiler inputs cannot be fingerprinted: there the output hash is the
 * freshness proof ({@see self::isFresh()}), and an output that is not byte-stable just misses and
 * recompiles.
 */
final class ShadowManifest
{
    private const MANIFEST_FILE = 'manifest.php';

    /** Its mtime is the time of the last {@see self::deleteUnusedShadows()} pass. */
    private const CLEANUP_STAMP_FILE = 'last-cleanup';

    private const CLEANUP_INTERVAL_SECONDS = 86_400;

    /**
     * A week without use, plus the most an mtime can lag behind the last use. Days rather than hours,
     * because a language server or an MCP server marks its shadows as used only at boot and can read
     * them again much later.
     */
    private const UNUSED_RETENTION_SECONDS = 7 * 86_400 + self::USE_MARK_INTERVAL_SECONDS;

    /**
     * How far in the past a use is recorded. psalm-mcp starts over when a file it scanned was modified
     * after it started, so a mark, by its own boot or by a run on the same day, must not look like a change.
     */
    private const USE_MARK_AGE_SECONDS = 86_400;

    /** An mtime younger than this is recent enough, which spares a warm run one write per template. */
    private const USE_MARK_INTERVAL_SECONDS = 2 * self::USE_MARK_AGE_SECONDS;

    /**
     * A shadow (named by {@see self::shadowPath()}, or with the SHA-1 prefix of releases before 4.22.4),
     * or a temp file an interrupted write left behind.
     */
    private const DELETABLE_FILE_PATTERN = '~^(?:(?:[0-9a-f]{16}|[0-9a-f]{40})-[0-9a-f]{32}\.php(?:\.tmp\.\w+)?|manifest\.php\.tmp\.\w+)$~D';

    /**
     * Bump when anything the plugin writes around a shadow changes for the same source: the marker
     * pass, the prelude ({@see PreludeBuilder}), suppression injection, or the `$attributes`
     * re-assert ({@see AttributesStripReassert}). It also invalidates a changed
     * manifest-entry layout. The shadow's own compiled bytes are never fingerprinted (see class
     * docblock), so besides a change of installed plugin build ({@see PluginBuildId}), which misses
     * the plugin's own checkout and path repositories, this is the only lever that self-invalidates
     * plugin-side derived facts such as the {@see ViewDataContract} cached in slot 5.
     */
    private const MARKER_PASS_VERSION = 14;

    /** {@see self::isFresh()}: the data-includes slot must have been collected for the entry to count as fresh. */
    public const SLOT_DATA_INCLUDES = 1;

    /**
     * @var array<string, array{0: string, 1: array<int, int>, 2: string, 3: array<int, list<string>>, 4: array{0: array<string, array{0: string, 1: int, 2: bool}>, 1: bool, 2: list<string>, 3: bool, 4: list<string>, 5: list<string>}, 5: array{0: list<string>, 1: bool}|null, 6: string, 7: string, 8: array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>}}>
     *      shadow path => [template path, lineMap, fingerprint, suppressions, contract,
     *      dataIncludes, compiled hash, shadow hash, token facts]. The dataIncludes slot is null when
     *      its collection pass was disabled.
     */
    private array $entries = [];

    /** @var array<string, string> template path => generation selected in this invocation */
    private array $activeGenerations = [];

    private ?string $fingerprintSuffix = null;

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly string $shadowDir,
        /**
         * {@see CompilerEnvironment::describe()}'s hash of every compiler input besides the
         * template source (custom directives, conditions, component maps, ...). Folded into
         * {@see self::fingerprint()} so an application that edits its own Blade wiring
         * invalidates its cached shadows instead of reusing bytes compiled under a different
         * environment. Empty by default: every existing call site (and every fixture in
         * {@see \Tests\Psalm\LaravelPlugin\Unit\Blade\ShadowManifestTest}) still gets a stable,
         * deterministic fingerprint without naming this parameter.
         */
        private readonly string $environment = '',
    ) {}

    /** Tolerates an absent or corrupt manifest file: starts empty either way. */
    public function load(): void
    {
        $this->activeGenerations = [];
        $path = $this->manifestPath();

        try {
            $this->entries = $this->normalizeEntries(\is_file($path) ? @include $path : null);
        } catch (\Throwable) {
            $this->entries = [];
        }
    }

    /**
     * Validates the shape of whatever `include` handed back — a var_export'd
     * array from a version of this same class, or arbitrary garbage if the
     * file was corrupted mid-write. Individually malformed entries are
     * dropped rather than failing the whole load.
     *
     * @return array<string, array{0: string, 1: array<int, int>, 2: string, 3: array<int, list<string>>, 4: array{0: array<string, array{0: string, 1: int, 2: bool}>, 1: bool, 2: list<string>, 3: bool, 4: list<string>, 5: list<string>}, 5: array{0: list<string>, 1: bool}|null, 6: string, 7: string, 8: array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>}}>
     *
     * @psalm-mutation-free
     */
    private function normalizeEntries(mixed $data): array
    {
        if (!\is_array($data)) {
            return [];
        }

        $entries = [];

        foreach ($data as $shadowPath => $entry) {
            // The exact arity gates entries written with a different slot layout. Recompiling is
            // safer than misreading a derived cache entry of a different shape.
            if (!\is_string($shadowPath) || !\is_array($entry) || \count($entry) !== 9) {
                continue;
            }

            $slots = \array_values($entry);
            [$templatePath, $lineMap, $hash] = $slots;
            [6 => $compiledHash, 7 => $shadowHash] = $slots;

            if (!\is_string($templatePath) || !\is_array($lineMap) || !\is_string($hash)
                || !\is_string($compiledHash) || !\is_string($shadowHash)
            ) {
                continue;
            }

            $validSuppressions = $this->normalizeSuppressions($slots[3]);

            if ($validSuppressions === null) {
                continue;
            }

            $validContract = $this->normalizeContract($slots[4]);

            if ($validContract === null) {
                continue;
            }


            $validDataIncludes = $this->normalizeViewNames($slots[5]);

            if ($validDataIncludes === false) {
                continue;
            }

            $validTokenFacts = $this->normalizeTokenFacts($slots[8]);

            if ($validTokenFacts === null) {
                continue;
            }

            $validLineMap = [];

            /** @psalm-suppress MixedAssignment untyped data straight from an included file */
            foreach ($lineMap as $shadowLine => $bladeLine) {
                if (!\is_int($shadowLine) || !\is_int($bladeLine)) {
                    continue 2;
                }

                $validLineMap[$shadowLine] = $bladeLine;
            }

            $entries[$shadowPath] = [$templatePath, $validLineMap, $hash, $validSuppressions, $validContract, $validDataIncludes, $compiledHash, $shadowHash, $validTokenFacts];
        }

        return $entries;
    }

    /**
     * The data-includes slot holds a list of names plus a "something here was not statically
     * resolvable" flag. Null means the collection pass was off when the entry was written; false
     * means the shape is wrong and drops the whole entry.
     *
     * @return array{0: list<string>, 1: bool}|null|false
     *
     * @psalm-pure
     */
    private function normalizeViewNames(mixed $data): array|false|null
    {
        if ($data === null) {
            return null;
        }

        if (!\is_array($data) || \count($data) !== 2) {
            return false;
        }

        [$viewNames, $dynamic] = \array_values($data);

        if (!\is_array($viewNames) || !\is_bool($dynamic)) {
            return false;
        }

        $validNames = [];

        /** @psalm-suppress MixedAssignment untyped data straight from an included file */
        foreach ($viewNames as $viewName) {
            if (!\is_string($viewName)) {
                return false;
            }

            $validNames[] = $viewName;
        }

        return [$validNames, $dynamic];
    }

    /**
     * An entry written by a plugin version with a different slot count is dropped rather than
     * migrated, which recompiles the template — the cheap, correct answer for a derived cache.
     *
     * @return array{0: array<string, array{0: string, 1: int, 2: bool}>, 1: bool, 2: list<string>, 3: bool, 4: list<string>, 5: list<string>}|null
     *         null when the shape is wrong, which drops the entry
     *
     * @psalm-mutation-free
     */
    private function normalizeContract(mixed $data): ?array
    {
        if (!\is_array($data) || \count($data) !== 6) {
            return null;
        }

        [$vars, $propsUnknown, $readVariables, $readsUnknown, $localVariables, $rawDeclared] = \array_values($data);

        if (!\is_array($vars) || !\is_bool($propsUnknown) || !\is_array($readVariables)
            || !\is_bool($readsUnknown) || !\is_array($localVariables) || !\is_array($rawDeclared)
        ) {
            return null;
        }

        $validReads = $this->normalizeNames($readVariables);
        $validLocals = $this->normalizeNames($localVariables);
        $validRaw = $this->normalizeNames($rawDeclared);

        if ($validReads === null || $validLocals === null || $validRaw === null) {
            return null;
        }

        $validVars = [];

        /** @psalm-suppress MixedAssignment untyped data straight from an included file */
        foreach ($vars as $name => $var) {
            if (!\is_string($name) || !\is_array($var) || \count($var) !== 3) {
                return null;
            }

            [$typeString, $line, $optional] = \array_values($var);

            if (!\is_string($typeString) || !\is_int($line) || !\is_bool($optional)) {
                return null;
            }

            $validVars[$name] = [$typeString, $line, $optional];
        }

        return [$validVars, $propsUnknown, $validReads, $readsUnknown, $validLocals, $validRaw];
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>}|null null when the shape is
     *         wrong, which drops the entry
     *
     * @psalm-mutation-free
     */
    private function normalizeTokenFacts(mixed $data): ?array
    {
        if (!\is_array($data) || \count($data) !== 4) {
            return null;
        }

        [$classLiterals, $tagClasses, $slotNames, $viewNames] = \array_values($data);

        if (!\is_array($classLiterals) || !\is_array($tagClasses) || !\is_array($slotNames) || !\is_array($viewNames)) {
            return null;
        }

        $validClassLiterals = $this->normalizeNames($classLiterals);
        $validTagClasses = $this->normalizeNames($tagClasses);
        $validSlotNames = $this->normalizeNames($slotNames);
        $validViewNames = $this->normalizeNames($viewNames);

        if ($validClassLiterals === null || $validTagClasses === null || $validSlotNames === null || $validViewNames === null) {
            return null;
        }

        return [$validClassLiterals, $validTagClasses, $validSlotNames, $validViewNames];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<string>|null null when anything in there is not a variable name
     *
     * @psalm-pure
     */
    private function normalizeNames(array $data): ?array
    {
        $names = [];

        /** @psalm-suppress MixedAssignment untyped data straight from an included file */
        foreach ($data as $name) {
            if (!\is_string($name)) {
                return null;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * @return array<int, list<string>>|null null when the shape is wrong, which drops the entry
     *
     * @psalm-pure
     */
    private function normalizeSuppressions(mixed $data): ?array
    {
        if (!\is_array($data)) {
            return null;
        }

        $suppressions = [];

        /** @psalm-suppress MixedAssignment untyped data straight from an included file */
        foreach ($data as $bladeLine => $rules) {
            if (!\is_int($bladeLine) || !\is_array($rules)) {
                return null;
            }

            $validRules = [];

            /** @psalm-suppress MixedAssignment untyped data straight from an included file */
            foreach ($rules as $rule) {
                if (!\is_string($rule)) {
                    return null;
                }

                $validRules[] = $rule;
            }

            $suppressions[$bladeLine] = $validRules;
        }

        return $suppressions;
    }

    /**
     * The facts the issue remap needs about a shadow, including for a template that was fresh
     * enough to skip recompiling this run.
     *
     * @psalm-mutation-free
     */
    public function shadowEntry(string $shadowPath): ?ShadowEntry
    {
        $entry = $this->entries[$shadowPath] ?? null;

        return $entry === null ? null : new ShadowEntry($entry[0], $entry[1], $entry[3]);
    }

    /**
     * @param int-mask-of<self::SLOT_*> $requiredSlots slots whose collection pass must have run for
     *        the entry to count as fresh; an entry written with that pass disabled forces a recompile
     *        so the collector actually runs for it.
     * @param string|null $compiledHash the hash of Blade's output this run, for an environment whose
     *        compiler inputs the fingerprint cannot cover: the entry is fresh only when it was built
     *        from the same output and the file still holds the shadow built from it. Every output of
     *        one source shares the shadow path, so a run that wrote another output's shadow and died
     *        (or an overlapping run) can leave the file from one generation and the entry from
     *        another. Null when the fingerprint covers every compiler input.
     */
    public function isFresh(string $templatePath, string $source, int $requiredSlots = 0, ?string $compiledHash = null): bool
    {
        $shadowPath = $this->shadowPath($templatePath, $source);
        $entry = $this->entries[$shadowPath] ?? null;

        if ($entry === null || $entry[2] !== $this->fingerprint($source)) {
            return false;
        }

        $current = $compiledHash === null
            ? \is_file($shadowPath)
            : $entry[6] === $compiledHash && @\hash_file('xxh128', $shadowPath) === $entry[7];

        if (!$current) {
            return false;
        }

        if (($requiredSlots & self::SLOT_DATA_INCLUDES) !== 0 && $entry[5] === null) {
            return false;
        }

        if (!$this->markUsed($shadowPath)) {
            return false;
        }

        $this->activeGenerations[$templatePath] = $shadowPath;

        return true;
    }

    /**
     * Keeps the mtime of a shadow at its last use, which {@see self::deleteUnusedShadows()} reads.
     *
     * @return bool false when the shadow is gone or empty
     */
    private function markUsed(string $shadowPath): bool
    {
        $mtime = @\filemtime($shadowPath);

        if ($mtime === false) {
            return false;
        }

        $now = \time();

        if ($mtime <= $now - self::USE_MARK_INTERVAL_SECONDS) {
            @\touch($shadowPath, $now - self::USE_MARK_AGE_SECONDS);
            \clearstatcache(true, $shadowPath);
        }

        // Another run can delete the shadow at any point here, and touch(), in this run or that one,
        // creates a missing file: an empty shadow would pass for a template without issues. A real one
        // has a prelude. The empty file stays, because store() may be replacing it right now.
        $size = @\filesize($shadowPath);

        return $size !== false && $size > 0;
    }

    /**
     * Where a template's shadow lives, whether or not it has been compiled yet. A caller that
     * skipped recompiling a fresh template still has to register the shadow with Psalm.
     */
    public function shadowPathFor(string $templatePath, string $source): string
    {
        return $this->shadowPath($templatePath, $source);
    }

    /**
     * The template's declared variables, including for a template that was fresh enough to skip
     * recompiling this run — which is why the contract is persisted rather than re-parsed.
     *
     * @psalm-mutation-free
     */
    public function contractFor(string $shadowPath): ?ViewDataContract
    {
        $entry = $this->entries[$shadowPath] ?? null;

        if ($entry === null) {
            return null;
        }

        [$vars, $propsUnknown, $readVariables, $readsUnknown, $localVariables, $rawDeclared] = $entry[4];

        $contractVars = [];

        foreach ($vars as $name => [$typeString, $line, $optional]) {
            $contractVars[$name] = new ContractVar($name, $typeString, $line, $optional);
        }

        return new ViewDataContract($contractVars, $propsUnknown, $readVariables, $readsUnknown, $localVariables, $rawDeclared);
    }

    /**
     * Writes the shadow file to disk and records it. Call flush() to persist the manifest itself.
     *
     * @param string                               $compiledHash {@see self::compiledHash()} of the Blade output the shadow was built from
     * @param array{0: list<string>, 1: bool}|null $dataIncludes the subset of references the shadow
     *        hands its whole scope to (`@include`, `@extends`, ...); null when that pass is disabled,
     *        distinct from "collected, found none" and making the read set decline
     */
    public function store(string $templatePath, string $source, string $compiledHash, ShadowResult $shadow, ViewDataContract $contract, ?array $dataIncludes = null): string
    {
        $shadowPath = $this->shadowPath($templatePath, $source);
        $pid = \getmypid();
        $tmpPath = $shadowPath . '.tmp.' . ($pid !== false ? $pid : 'unknown');

        if (@\file_put_contents($tmpPath, $shadow->contents) === false) {
            // Capture the reason before the cleanup unlink() below, which fails and overwrites it
            // whenever the temp file was never created (only a partial write, e.g. disk full mid-
            // write, actually leaves one behind for that unlink to remove).
            $detail = $this->lastErrorDetail();
            @\unlink($tmpPath);

            throw new \RuntimeException("cannot write shadow file '{$shadowPath}'{$detail}");
        }

        if (!@\rename($tmpPath, $shadowPath)) {
            $detail = $this->lastErrorDetail();
            @\unlink($tmpPath);

            throw new \RuntimeException("cannot write shadow file '{$shadowPath}'{$detail}");
        }

        $vars = [];

        foreach ($contract->vars as $name => $var) {
            $vars[$name] = [$var->typeString, $var->declarationLine, $var->optional];
        }

        $this->activeGenerations[$templatePath] = $shadowPath;
        $this->entries[$shadowPath] = [
            $templatePath,
            $shadow->lineMap,
            $this->fingerprint($source),
            $shadow->suppressions,
            [$vars, $contract->propsUnknown, $contract->readVariables, $contract->readsUnknown, $contract->localVariables, $contract->rawDeclaredVariables],
            $dataIncludes,
            $compiledHash,
            \hash('xxh128', $shadow->contents),
            self::tokenFacts($shadow->contents),
        ];

        return $shadowPath;
    }

    /**
     * What the shadow's tokens name, including for a template fresh enough to skip recompiling this run, so that
     * a warm run doesn't tokenize every shadow again: the class names in its string literals
     * ({@see ClassLiteralCollector}), and the component classes, named slots and views its tags render
     * ({@see ComponentTagCollector}). Null for an unknown shadow path.
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>}|null
     *
     * @psalm-mutation-free
     */
    public function tokenFactsFor(string $shadowPath): ?array
    {
        return $this->entries[$shadowPath][8] ?? null;
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>}
     */
    private static function tokenFacts(string $shadowSource): array
    {
        $tokens = \token_get_all($shadowSource);
        [$tagClasses, $slotNames, $viewNames] = ComponentTagCollector::collect($tokens);

        return [(new ClassLiteralCollector())->collectFromTokens($tokens), $tagClasses, $slotNames, $viewNames];
    }

    /** @psalm-pure */
    public static function compiledHash(string $compiled): string
    {
        return \hash('xxh128', $compiled);
    }


    /**
     * The view names the compiled shadow hands its whole scope to, including for a template that was
     * fresh enough to skip recompiling this run. Null for an unknown shadow path or one whose entry
     * was written with data-include collection disabled.
     *
     * @return array{0: list<string>, 1: bool}|null
     *
     * @psalm-mutation-free
     */
    public function dataIncludesFor(string $shadowPath): ?array
    {
        return $this->entries[$shadowPath][5] ?? null;
    }

    /**
     * Removes deleted-template shadows and retires superseded live-template entries.
     *
     * @param list<string> $liveTemplatePaths
     * @param bool $complete false when templates may exist that the list lacks: no template counts as deleted then
     */
    public function prune(array $liveTemplatePaths, bool $complete = true): void
    {
        $live = \array_flip($liveTemplatePaths);

        foreach ($this->entries as $shadowPath => $entry) {
            if (!$complete || isset($live[$entry[0]])) {
                if (isset($this->activeGenerations[$entry[0]])
                    && $this->activeGenerations[$entry[0]] !== $shadowPath
                ) {
                    // Another invocation can still be analyzing these bytes. Retire metadata
                    // now; deleteUnusedShadows() reclaims the file once nothing has used it for a while.
                    $this->markUsed($shadowPath);
                    unset($this->entries[$shadowPath]);
                }

                continue;
            }

            @\unlink($shadowPath);
            unset($this->entries[$shadowPath]);
        }
    }

    /** Atomic write: temp file + rename, so a crash mid-write never corrupts the manifest. */
    public function flush(): void
    {
        $path = $this->manifestPath();
        $pid = \getmypid();
        $tmpPath = $path . '.tmp.' . ($pid !== false ? $pid : 'unknown');

        if (@\file_put_contents($tmpPath, "<?php\n\nreturn " . \var_export($this->entries, true) . ";\n") === false) {
            return;
        }

        if (!@\rename($tmpPath, $path)) {
            @\unlink($tmpPath);
        }
    }

    /**
     * Deletes the shadows that no manifest entry names and no run has used for at least a week. Runs at
     * most once a day. Reads the directory, because a retired shadow has no entry left. A file that
     * cannot be deleted waits for the next pass.
     */
    public function deleteUnusedShadows(): void
    {
        $now = \time();
        $stampPath = $this->shadowDir . \DIRECTORY_SEPARATOR . self::CLEANUP_STAMP_FILE;
        $lastCleanup = @\filemtime($stampPath);

        if ($lastCleanup !== false && $lastCleanup > $now - self::CLEANUP_INTERVAL_SECONDS) {
            return;
        }

        // Stamped first, so that overlapping runs do not all list the directory.
        if (!@\touch($stampPath)) {
            return;
        }

        $files = @\scandir($this->shadowDir, \SCANDIR_SORT_NONE);

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            $path = $this->shadowDir . \DIRECTORY_SEPARATOR . $file;

            if (isset($this->entries[$path]) || \preg_match(self::DELETABLE_FILE_PATTERN, $file) !== 1) {
                continue;
            }

            $lastUsed = @\filemtime($path);

            if ($lastUsed !== false && $lastUsed < $now - self::UNUSED_RETENTION_SECONDS) {
                @\unlink($path);
            }
        }
    }

    private function shadowPath(string $templatePath, string $source): string
    {
        return $this->shadowDir . \DIRECTORY_SEPARATOR . \hash('xxh3', $templatePath) . '-' . $this->fingerprint($source) . '.php';
    }

    /** The OS-level reason for the most recently suppressed warning, if any, as ": <message>". */
    private function lastErrorDetail(): string
    {
        $error = \error_get_last();

        return $error !== null ? ": {$error['message']}" : '';
    }

    /**
     * @psalm-mutation-free
     */
    private function manifestPath(): string
    {
        return $this->shadowDir . \DIRECTORY_SEPARATOR . self::MANIFEST_FILE;
    }

    private function fingerprint(string $source): string
    {
        // Everything but the source is fixed for the process, and the plugin build id costs a
        // Composer lookup, so the suffix is built once rather than per template.
        // `short_open_tag` decides whether PHP's tokenizer, which every reader of the shadow parses
        // with, reads `<?` as code or text: the same bytes yield another prelude and read set. Taken
        // raw: two spellings of one setting (`On`, `1`) only cost one extra recompile. `ini_get()` is `false`
        // only for an unknown option, which this one is not.
        if ($this->fingerprintSuffix === null) {
            $shortOpenTag = \ini_get('short_open_tag');
            $this->fingerprintSuffix = '|' . self::MARKER_PASS_VERSION . '|' . Application::VERSION . '|'
                . PluginBuildId::current() . '|' . $this->environment . '|' . ($shortOpenTag === false ? '' : $shortOpenTag);
        }

        return \hash('xxh128', $source . $this->fingerprintSuffix);
    }
}
