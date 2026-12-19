<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Schema;

use Illuminate\Database\Schema\Builder;
use Psalm\LaravelPlugin\Internal\AtomicFileWriter;
use Psalm\LaravelPlugin\Internal\PluginBuildId;

/**
 * Fingerprint-based disk cache for parsed migration schema.
 *
 * Avoids re-parsing all migration files on every Psalm run when they haven't changed.
 * The cache key is a hash of sorted file paths + file content hashes + plugin build id,
 * so any file change or plugin upgrade automatically invalidates the cache.
 *
 * Inspired by Larastan's MigrationCache (src/Properties/MigrationCache.php).
 *
 * @internal
 */
final class MigrationCache
{
    private const CACHE_PREFIX = 'psalm_laravel_migrations_';

    private const CACHE_EXTENSION = '.cache';

    private bool $cacheHit = false;

    private bool $cacheWritten = false;

    /** Diagnostic message when cache read fails (corrupt data, permission errors) */
    private ?string $readFailureReason = null;

    /** Diagnostic message when cache write fails (disk full, permission errors) */
    private ?string $writeFailureReason = null;

    /** @psalm-mutation-free */
    public function __construct(
        private readonly string $cacheDirectory,
    ) {}

    /**
     * Return cached schema tables if the fingerprint matches, otherwise
     * execute the callback, cache the result, and return it.
     *
     * Any cache failure (read, write, corrupt data) degrades gracefully
     * to a full parse — caching never blocks analysis.
     *
     * @param list<string> $migrationFiles PHP migration file paths
     * @param list<string> $sqlDumpFiles SQL schema dump file paths
     * @param callable(): SchemaAggregator $compute
     */
    public function remember(array $migrationFiles, array $sqlDumpFiles, callable $compute): SchemaAggregator
    {
        $fingerprint = $this->generateFingerprint($migrationFiles, $sqlDumpFiles);
        $cachePath = $this->getCachePath($fingerprint);

        $cached = $this->readFromCache($cachePath);

        if ($cached instanceof \Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator) {
            $this->cacheHit = true;

            return $cached;
        }

        $this->cacheHit = false;

        $schema = $compute();

        $this->writeToCache($cachePath, $schema);
        $this->cleanupOldCacheFiles($fingerprint);

        return $schema;
    }

    public function wasCacheHit(): bool
    {
        return $this->cacheHit;
    }

    public function wasCacheWritten(): bool
    {
        return $this->cacheWritten;
    }

    /**
     * Generate a fingerprint from file contents and plugin build id.
     *
     * Uses sorted file paths + content hashes so file discovery order does not
     * affect the fingerprint. Content hashing (rather than modification times)
     * keeps the cache usable on machines that do not preserve mtimes, most
     * notably CI runners, where a fresh checkout stamps every file with the
     * checkout time. Psalm core fingerprints its own caches the same way.
     * The plugin build id is included so a plugin upgrade (which may change
     * schema parsing logic) automatically invalidates the cache.
     *
     * @param list<string> $migrationFiles
     * @param list<string> $sqlDumpFiles
     */
    private function generateFingerprint(array $migrationFiles, array $sqlDumpFiles): string
    {
        $entries = [];

        foreach ($migrationFiles as $file) {
            $entries[] = 'M:' . $file . ':' . $this->hashFileContents($file);
        }

        foreach ($sqlDumpFiles as $file) {
            $entries[] = 'S:' . $file . ':' . $this->hashFileContents($file);
        }

        \sort($entries);

        $data = \implode('|', $entries);

        // Include the plugin build so schema parsing changes in new releases
        // and dev commits automatically invalidate the cache
        $data .= '|V:' . PluginBuildId::current();

        // morphs() columns depend on a provider-set static, not on any migration file
        $data .= '|K:' . Builder::$defaultMorphKeyType;

        return \hash('xxh128', $data);
    }

    /**
     * Hash a file's contents, falling back to a constant when it cannot be read.
     *
     * An unreadable file yields the same value as an empty one, which is
     * acceptable: the file list itself is part of the fingerprint, so an
     * appearing or disappearing file still invalidates the cache.
     *
     * @psalm-capabilities io
     */
    private function hashFileContents(string $file): string
    {
        $hash = @\hash_file('xxh128', $file);

        return $hash !== false ? $hash : '0';
    }

    /** @psalm-mutation-free */
    private function getCachePath(string $fingerprint): string
    {
        return $this->cacheDirectory . \DIRECTORY_SEPARATOR . self::CACHE_PREFIX . $fingerprint . self::CACHE_EXTENSION;
    }

    private function readFromCache(string $cachePath): ?SchemaAggregator
    {
        if (!\is_file($cachePath)) {
            return null;
        }

        $contents = @\file_get_contents($cachePath);

        if ($contents === false) {
            $this->readFailureReason = "cannot read cache file '{$cachePath}' — check file permissions";

            return null;
        }

        // Restrict allowed classes to prevent deserialization of unexpected types,
        // and suppress warnings on corrupted/incompatible data. A payload whose shape no longer matches a typed
        // property throws instead of warning: treat it as incompatible too.
        try {
            $data = @\unserialize($contents, [
                'allowed_classes' => [SchemaAggregator::class, SchemaTable::class, SchemaColumn::class, SchemaColumnDefault::class],
            ]);
        } catch (\Throwable) {
            $data = false;
        }

        // Older plugin builds stored a bare table map.
        if (\is_array($data)) {
            $this->readFailureReason = "migration schema cache file '{$cachePath}' is from an older plugin build, rebuilding it";

            return null;
        }

        if (!$data instanceof SchemaAggregator) {
            $this->readFailureReason = "corrupt or incompatible cache file '{$cachePath}' — delete it or run with --clear-cache";

            return null;
        }

        return $data;
    }

    /**
     * Returns a diagnostic message if the cache read failed for a reason
     * other than a simple miss (file not found). Null means cache miss or hit.
     *
     * @psalm-mutation-free
     */
    public function getReadFailureReason(): ?string
    {
        return $this->readFailureReason;
    }

    /**
     * Returns a diagnostic message if the cache write failed.
     * Null means write succeeded or was not attempted (cache hit).
     *
     * @psalm-mutation-free
     */
    public function getWriteFailureReason(): ?string
    {
        return $this->writeFailureReason;
    }

    /**
     * Write cache data atomically so concurrent Psalm runs cannot observe a partially written cache file.
     */
    private function writeToCache(string $cachePath, SchemaAggregator $schema): void
    {
        $failure = AtomicFileWriter::write($cachePath, \serialize($schema));

        if ($failure === null) {
            $this->cacheWritten = true;
        } else {
            $this->writeFailureReason = "cannot write cache file '{$cachePath}': {$failure}";
        }
    }

    /**
     * Remove stale cache files that don't match the current fingerprint.
     *
     * Runs after every cache miss to prevent unbounded accumulation
     * of old cache files as migrations change over time.
     */
    private function cleanupOldCacheFiles(string $currentFingerprint): void
    {
        $pattern = $this->cacheDirectory . \DIRECTORY_SEPARATOR . self::CACHE_PREFIX . '*' . self::CACHE_EXTENSION;

        $currentCachePath = $this->getCachePath($currentFingerprint);

        $files = \glob($pattern);

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if ($file !== $currentCachePath) {
                @\unlink($file);
            }
        }
    }
}
