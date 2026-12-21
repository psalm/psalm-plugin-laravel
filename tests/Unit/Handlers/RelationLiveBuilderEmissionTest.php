<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelRelationMissingTypeArgumentsHandler;
use Symfony\Component\Process\Process;

#[CoversClass(ModelRelationMissingTypeArgumentsHandler::class)]
#[Group('subprocess')]
final class RelationLiveBuilderEmissionTest extends TestCase
{
    #[Test]
    public function keeps_missing_type_arguments_when_construction_can_intercept_forwarding(): void
    {
        if (!\class_exists('Psalm\Issue\MissingTypeArguments')) {
            $this->markTestSkipped('This Psalm version does not emit MissingTypeArguments.');
        }

        $cacheDir = \sys_get_temp_dir() . '/psalm-laravel-relation-builder-' . \bin2hex(\random_bytes(6));
        $process = new Process(
            [\PHP_BINARY, \dirname(__DIR__, 3) . '/vendor/bin/psalm', '-c', 'psalm.xml', '--no-cache', '--threads=1', '--scan-threads=1', '--no-progress', '--output-format=json'],
            __DIR__ . '/Fixtures/RelationLiveBuilder',
            ['XDG_CACHE_HOME' => $cacheDir, 'TMPDIR' => $cacheDir . '/'],
        );
        $process->setTimeout(60);

        try {
            $process->run();
        } finally {
            (new Filesystem())->deleteDirectory($cacheDir);
        }

        $stderr = $process->getErrorOutput();
        $this->assertStringNotContainsString('Laravel plugin: application bootstrap failed', $stderr);
        $issues = \json_decode($process->getOutput(), true);
        $this->assertIsArray($issues, $stderr);

        $returns = [];
        foreach ($issues as $issue) {
            if (\is_array($issue) && ($issue['type'] ?? null) === 'MissingTypeArguments') {
                $message = $issue['message'] ?? null;
                $this->assertIsString($message);
                $this->assertSame(1, \preg_match('/^The type of what RelationLiveBuilderFixture\\\\(\w+::\w+) returns names /', $message, $matches), $message);
                $returns[] = $matches[1];
            }
        }

        $this->assertEqualsCanonicalizing([
            'Book::customer',
            'Book::withBootHook',
            'Book::withInitializer',
            'Book::withKeyNameHook',
            'Book::withQueryHook',
            'Book::withRelatedConnectionHook',
            'Book::withScopeExtender',
            'Book::withTraitHook',
            'ConnectionNameHookModel::withOwnerConnectionHook',
            'OpenBook::inherited',
        ], $returns);
    }
}
