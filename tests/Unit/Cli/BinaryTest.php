<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Cli;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversNothing]
#[Group('subprocess')]
final class BinaryTest extends TestCase
{
    /** The layout of docs/illuminate-components.md: Psalm is not in the vendor/ of the project. */
    #[Test]
    public function it_starts_when_the_vendor_directory_of_the_project_has_no_plugin(): void
    {
        $root = \sys_get_temp_dir() . '/' . \uniqid('psalm-laravel-binary-', true);
        \mkdir($root . '/vendor', recursive: true);
        \file_put_contents($root . '/vendor/autoload.php', '<?php');

        $process = new Process([\PHP_BINARY, \dirname(__DIR__, 3) . '/bin/psalm-laravel', 'list', '--raw'], $root);
        $process->run();

        \unlink($root . '/vendor/autoload.php');
        \rmdir($root . '/vendor');
        \rmdir($root);

        $this->assertStringContainsString('diagnose', $process->getOutput(), $process->getErrorOutput());
    }
}
