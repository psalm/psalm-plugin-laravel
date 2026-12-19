<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Eloquent\Schema;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Internal\Provider\StatementsProvider;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\MigrationCache;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaAggregator;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumn;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumnDefault;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaTable;

#[CoversClass(MigrationCache::class)]
final class MigrationCacheTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = \sys_get_temp_dir() . '/psalm-migration-cache-test-' . \getmypid();
        \mkdir($this->cacheDir, 0777, true);
    }

    /** @param array<string, SchemaTable> $tables */
    private static function schema(array $tables): SchemaAggregator
    {
        $schema = new SchemaAggregator();
        $schema->tables = $tables;

        return $schema;
    }

    protected function tearDown(): void
    {
        // Clean up all cache files
        $files = \glob($this->cacheDir . '/*');

        if ($files !== false) {
            foreach ($files as $file) {
                @\unlink($file);
            }
        }

        @\rmdir($this->cacheDir);
    }

    #[Test]
    public function cache_hit_skips_compute(): void
    {
        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;
            $table = new SchemaTable();
            $table->setColumn(new SchemaColumn('email', 'string'));

            return self::schema(['users' => $table]);
        };

        // First call — cache miss
        $cache->remember([], [], $compute);
        $this->assertSame(1, $callCount);
        $this->assertFalse($cache->wasCacheHit());

        // Second call with same files — cache hit
        $tables = $cache->remember([], [], $compute);
        $this->assertSame(1, $callCount);
        $this->assertTrue($cache->wasCacheHit());
        $this->assertArrayHasKey('users', $tables->tables);
        $this->assertSame('string', $tables->tables['users']->columns['email']->type);
        $this->assertNull($cache->getReadFailureReason());
    }

    #[Test]
    public function cache_invalidates_when_migration_file_changes(): void
    {
        $migrationFile = $this->cacheDir . '/migration.php';
        \file_put_contents($migrationFile, '<?php // v1');

        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return self::schema(['users' => new SchemaTable()]);
        };

        // First call — miss
        $cache->remember([$migrationFile], [], $compute);
        $this->assertSame(1, $callCount);

        // Same file, same contents — hit
        $cache->remember([$migrationFile], [], $compute);
        $this->assertSame(1, $callCount);

        // Different contents — miss
        \file_put_contents($migrationFile, '<?php // v2');
        \clearstatcache(true, $migrationFile);
        $cache->remember([$migrationFile], [], $compute);
        $this->assertSame(2, $callCount);
    }

    #[Test]
    public function cache_survives_modification_time_changes(): void
    {
        $migrationFile = $this->cacheDir . '/migration.php';
        \file_put_contents($migrationFile, '<?php // v1');
        \touch($migrationFile, \time() - 3600);

        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return self::schema(['users' => new SchemaTable()]);
        };

        $cache->remember([$migrationFile], [], $compute);
        $this->assertSame(1, $callCount);

        // A fresh checkout rewrites mtimes without changing contents — still a hit
        \touch($migrationFile, \time());
        \clearstatcache(true, $migrationFile);
        $cache->remember([$migrationFile], [], $compute);
        $this->assertSame(1, $callCount);
    }

    #[Test]
    public function cache_invalidates_when_file_added(): void
    {
        $file1 = $this->cacheDir . '/migration1.php';
        \file_put_contents($file1, '<?php // 1');

        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        };

        // First call with one file
        $cache->remember([$file1], [], $compute);
        $this->assertSame(1, $callCount);

        // Add a second file — different fingerprint → miss
        $file2 = $this->cacheDir . '/migration2.php';
        \file_put_contents($file2, '<?php // 2');
        $cache->remember([$file1, $file2], [], $compute);
        $this->assertSame(2, $callCount);
    }

    #[Test]
    public function corrupted_cache_falls_back_to_compute(): void
    {
        $cache = new MigrationCache($this->cacheDir);

        // First call to populate cache
        $cache->remember([], [], static fn(): SchemaAggregator => self::schema(['users' => new SchemaTable()]));

        // Corrupt all cache files
        $files = \glob($this->cacheDir . '/psalm_laravel_migrations_*.cache');
        $this->assertNotFalse($files);
        $this->assertNotEmpty($files, 'Cache file should have been created by remember()');

        foreach ($files as $file) {
            \file_put_contents($file, 'corrupted data');
        }

        // Should fall back to compute
        $callCount = 0;
        $cache->remember([], [], static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        });
        $this->assertSame(1, $callCount);
        $this->assertFalse($cache->wasCacheHit());
        $reason = $cache->getReadFailureReason();
        $this->assertNotNull($reason);
        $this->assertStringContainsString('corrupt or incompatible', $reason);
    }

    #[Test]
    public function a_payload_whose_property_type_changed_falls_back_to_compute(): void
    {
        $cache = new MigrationCache($this->cacheDir);
        $cache->remember([], [], static fn(): SchemaAggregator => new SchemaAggregator());

        $files = \glob($this->cacheDir . '/psalm_laravel_migrations_*.cache');
        $this->assertNotFalse($files);
        $this->assertNotEmpty($files);

        // A typed property holding the wrong type makes unserialize() throw a TypeError.
        $payload = \str_replace('s:6:"tables";a:0:{}', 's:6:"tables";i:1;', \serialize(new SchemaAggregator()));
        foreach ($files as $file) {
            \file_put_contents($file, $payload);
        }

        $callCount = 0;
        $cache->remember([], [], static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        });

        $this->assertSame(1, $callCount);
        $this->assertStringContainsString('corrupt or incompatible', $cache->getReadFailureReason() ?? '');
    }

    #[Test]
    public function old_cache_files_are_cleaned_up(): void
    {
        $cache = new MigrationCache($this->cacheDir);

        // First call creates a cache file
        $cache->remember([], [], static fn(): SchemaAggregator => new SchemaAggregator());

        $firstCacheFiles = \glob($this->cacheDir . '/psalm_laravel_migrations_*.cache');
        $this->assertNotFalse($firstCacheFiles);
        $this->assertCount(1, $firstCacheFiles);

        // Second call with different files — creates new cache, cleans old
        $file = $this->cacheDir . '/new_migration.php';
        \file_put_contents($file, '<?php');
        $cache->remember([$file], [], static fn(): SchemaAggregator => new SchemaAggregator());

        $secondCacheFiles = \glob($this->cacheDir . '/psalm_laravel_migrations_*.cache');
        $this->assertNotFalse($secondCacheFiles);
        $this->assertCount(1, $secondCacheFiles);

        // The file should be different from the first
        $this->assertNotSame($firstCacheFiles[0], $secondCacheFiles[0]);
    }

    #[Test]
    public function preserves_column_defaults_and_enum_options(): void
    {
        $cache = new MigrationCache($this->cacheDir);

        $cache->remember([], [], static function (): SchemaAggregator {
            $table = new SchemaTable();
            $table->setColumn(new SchemaColumn('status', 'enum', false, ['draft', 'published'], default: SchemaColumnDefault::resolved('draft')));
            $table->setColumn(new SchemaColumn('score', 'float', false, default: SchemaColumnDefault::unresolvable()));
            $table->setColumn(new SchemaColumn('name', 'string'));
            $table->setColumn(new SchemaColumn('id', 'int', unsigned: true));

            return self::schema(['posts' => $table]);
        });

        // Read from cache
        $cached = $cache->remember([], [], fn(): SchemaAggregator => $this->fail('Should not compute'));
        $this->assertTrue($cache->wasCacheHit());

        $status = $cached->tables['posts']->columns['status'];
        $this->assertSame(['draft', 'published'], $status->options);
        $this->assertInstanceOf(\Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumnDefault::class, $status->default);
        $this->assertTrue($status->default->resolvable);
        $this->assertSame('draft', $status->default->value);

        $score = $cached->tables['posts']->columns['score'];
        $this->assertInstanceOf(\Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumnDefault::class, $score->default);
        $this->assertFalse($score->default->resolvable);

        $name = $cached->tables['posts']->columns['name'];
        $this->assertNotInstanceOf(\Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaColumnDefault::class, $name->default);
        $this->assertTrue($cached->tables['posts']->columns['id']->unsigned);
    }

    #[Test]
    public function round_trips_per_connection_tables(): void
    {
        $cache = new MigrationCache($this->cacheDir);
        $compute = static function (): SchemaAggregator {
            $schema = new SchemaAggregator();
            $schema->addStatements(StatementsProvider::parseStatements(<<<'PHP'
                <?php
                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\Schema;

                return new class extends Migration {
                    public function up(): void
                    {
                        Schema::create('events', function (Blueprint $table): void {
                            $table->id();
                        });
                        Schema::connection('logs')->create('events', function (Blueprint $table): void {
                            $table->string('message');
                        });
                    }
                };
                PHP, \PHP_VERSION_ID));

            return $schema;
        };

        $fresh = $cache->remember([], [], $compute);
        $cached = $cache->remember([], [], $compute);

        $this->assertTrue($cache->wasCacheHit());
        $this->assertEquals($fresh, $cached);
        $this->assertArrayHasKey('message', $cached->findTable('logs', 'events')->columns ?? []);
        $this->assertArrayHasKey('id', $cached->findTable(null, 'events')->columns ?? []);
    }

    #[Test]
    public function a_table_map_from_an_older_build_is_reparsed(): void
    {
        $cache = new MigrationCache($this->cacheDir);
        $cache->remember([], [], static fn(): SchemaAggregator => new SchemaAggregator());

        $files = \glob($this->cacheDir . '/psalm_laravel_migrations_*.cache');
        $this->assertNotFalse($files);
        foreach ($files as $file) {
            \file_put_contents($file, \serialize(['users' => new SchemaTable()]));
        }

        $callCount = 0;
        $cache->remember([], [], static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        });

        $this->assertSame(1, $callCount);
        $this->assertStringContainsString('older plugin build', $cache->getReadFailureReason() ?? '');
    }

    #[Test]
    public function unwritable_cache_dir_falls_back_to_compute(): void
    {
        $cache = new MigrationCache('/nonexistent/path/that/cannot/exist');
        $callCount = 0;

        $tables = $cache->remember([], [], static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return self::schema(['users' => new SchemaTable()]);
        });

        $this->assertSame(1, $callCount);
        $this->assertFalse($cache->wasCacheHit());
        $this->assertFalse($cache->wasCacheWritten());
        $this->assertArrayHasKey('users', $tables->tables);
    }

    #[Test]
    public function file_order_does_not_affect_fingerprint(): void
    {
        $fileA = $this->cacheDir . '/a_migration.php';
        $fileB = $this->cacheDir . '/b_migration.php';
        \file_put_contents($fileA, '<?php // a');
        \file_put_contents($fileB, '<?php // b');

        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        };

        // First call with [A, B]
        $cache->remember([$fileA, $fileB], [], $compute);
        $this->assertSame(1, $callCount);

        // Second call with [B, A] — same fingerprint → cache hit
        $cache->remember([$fileB, $fileA], [], $compute);
        $this->assertSame(1, $callCount);
        $this->assertTrue($cache->wasCacheHit());
    }

    #[Test]
    public function sql_dump_files_included_in_fingerprint(): void
    {
        $cache = new MigrationCache($this->cacheDir);
        $callCount = 0;

        $compute = static function () use (&$callCount): SchemaAggregator {
            $callCount++;

            return new SchemaAggregator();
        };

        $sqlDump = $this->cacheDir . '/schema.sql';
        \file_put_contents($sqlDump, 'CREATE TABLE users (id INT);');

        // Without SQL dump
        $cache->remember([], [], $compute);
        $this->assertSame(1, $callCount);

        // With SQL dump — different fingerprint → miss
        $cache->remember([], [$sqlDump], $compute);
        $this->assertSame(2, $callCount);
    }
}
