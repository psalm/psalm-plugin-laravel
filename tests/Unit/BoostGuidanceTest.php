<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Type\TaintKind;

/**
 * Laravel Boost copies resources/boost into the coding agents of plugin users, so a name that Psalm
 * renamed or a wrong path becomes an instruction the agent follows. The behavioral claims are covered by
 * SafeBoostSkillFixExamples.phpt and TaintedBoostSkillBadExamples.phpt.
 */
#[CoversNothing]
final class BoostGuidanceTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    #[Test]
    public function every_taint_issue_named_in_the_guidance_exists(): void
    {
        \preg_match_all('/\bTainted[A-Z]\w+/', self::guidance(), $matches);
        $this->assertNotEmpty($matches[0]);

        foreach (\array_unique($matches[0]) as $issue) {
            $this->assertFileExists(self::ROOT . "/vendor/vimeo/psalm/docs/running_psalm/issues/{$issue}.md");
        }
    }

    #[Test]
    public function every_taint_kind_named_in_the_guidance_exists(): void
    {
        $guidance = self::guidance();
        \preg_match_all('/^\| `Tainted\w+` \| `(\w+)` \|$/m', $guidance, $table);
        \preg_match_all('/@psalm-taint-escape (\w+)/', $guidance, $annotations);
        $this->assertNotEmpty($table[1], 'The issue-to-kind table was not found; its format changed');

        foreach (\array_unique([...$table[1], ...$annotations[1]]) as $kind) {
            $this->assertArrayHasKey($kind, TaintKind::TAINT_NAMES);
        }
    }

    #[Test]
    public function every_vendor_path_named_in_the_guidance_exists(): void
    {
        \preg_match_all('~\bvendor/[\w-]+/[\w-]+/[\w/-]*~', self::guidance(), $matches);
        $this->assertNotEmpty($matches[0]);

        foreach (\array_unique($matches[0]) as $path) {
            // The plugin is the root package here and a dependency in the user's project.
            $local = \str_starts_with($path, 'vendor/psalm/plugin-laravel/')
                ? \substr($path, \strlen('vendor/psalm/plugin-laravel/'))
                : $path;
            $this->assertDirectoryExists(self::ROOT . '/' . $local, "The guidance names {$path}");
        }
    }

    private static function guidance(): string
    {
        $guidance = '';
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/resources/boost', \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            $guidance .= \file_get_contents($file->getPathname()) . "\n";
        }

        return $guidance;
    }
}
