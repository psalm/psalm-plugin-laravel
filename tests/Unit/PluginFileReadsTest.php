<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Plugin;

#[CoversClass(Plugin::class)]
final class PluginFileReadsTest extends TestCase
{
    #[Test]
    public function it_declares_the_schema_files_without_a_plugin_config(): void
    {
        $reads = (new Plugin())->getFileReads();

        $this->assertSame(['database/migrations', 'database/schema'], $reads->paths);
        // loadMigrationsFrom() can add directories the plugin cannot name before the boot
        $this->assertFalse($reads->exhaustive);
    }

    #[Test]
    public function a_migration_change_keeps_the_psalm_cache_when_migrations_are_not_read(): void
    {
        $config = new \SimpleXMLElement('<pluginClass><modelProperties columnFallback="none" /></pluginClass>');

        $this->assertSame([], (new Plugin())->getFileReads($config)->paths);
    }
}
