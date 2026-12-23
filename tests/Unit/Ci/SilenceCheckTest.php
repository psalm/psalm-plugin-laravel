<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs `bin/ci/silence-check.php` in a throwaway repository: what it misses looks exactly like a clean change.
 */
final class SilenceCheckTest extends TestCase
{
    private const CONFIG = '<psalm errorLevel="1" minTypeCoverage="100"><projectFiles><directory name="src"/>'
        . '<ignoreFiles><directory name="vendor"/></ignoreFiles></projectFiles><issueHandlers/></psalm>';

    private const BASELINE = '<files><file src="a.php"><MixedAssignment><code>$a</code></MixedAssignment></file></files>';

    private string $repository;

    #[\Override]
    protected function setUp(): void
    {
        $this->repository = \sys_get_temp_dir() . '/silence-check-test-' . \bin2hex(\random_bytes(6));
        \mkdir($this->repository);
        $this->execute(['git', 'init', '-q']);
        $this->commit([
            'psalm.xml' => self::CONFIG,
            'psalm-baseline.xml' => self::BASELINE,
            'src/A.php' => "<?php\n/** @psalm-suppress MixedAssignment */\n\$a = b();\n",
            'tests/Unit/ATest.php' => "<?php\n",
            'tests/psalm/default/fixtures/Safe.php' => "<?php\necho 1;\n",
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->execute(['rm', '-rf', $this->repository]);
    }

    /** @param array<string, string|null> $files */
    #[Test]
    #[DataProvider('silencers')]
    public function a_silencer_is_reported(array $files, string $kind, bool $warn): void
    {
        $this->commit($files);
        $findings = $this->findings();

        $this->assertCount(1, $findings, \print_r($findings, true));
        $this->assertSame([$kind, $warn], [$findings[0]['kind'], $findings[0]['warn']]);
    }

    /** @return iterable<string, array{array<string, string|null>, string, bool}> */
    public static function silencers(): iterable
    {
        $line = static fn(string $comment): array => ['src/B.php' => "<?php\n{$comment}\n\$b = c();\n"];

        yield 'suppression without a reason' => [$line('/** @psalm-suppress MixedAssignment */'), 'suppression', true];
        yield 'several issues without a reason' => [$line(' * @psalm-suppress MixedAssignment, InvalidCast'), 'suppression', true];
        yield 'suppression with a reason' => [$line('/** @psalm-suppress MixedAssignment untyped file */'), 'suppression', false];
        yield 'reason after a dash' => [$line('/** @psalm-suppress TaintedSql -- column allowlist */'), 'suppression', false];
        yield 'all taint hidden, reason or not' => [$line('/** @psalm-suppress TaintedInput -- safe */'), 'suppression', true];
        yield 'Blade comment' => [['resources/a.blade.php' => '{{-- @psalm-suppress TaintedHtml --}}'], 'suppression', true];
        yield 'taint escape' => [['stubs/a.phpstub' => "<?php\n/** @psalm-taint-escape html */\n"], 'taint escape', false];
        yield 'skipped test' => [['tests/Unit/ATest.php' => "<?php\n\$this->markTestSkipped('x');\n"], 'skipped test', false];
        yield 'deleted test' => [['tests/Unit/ATest.php' => null], 'deleted test', false];
        yield 'deleted suite fixture' => [['tests/psalm/default/fixtures/Safe.php' => null], 'deleted test', false];

        $config = static fn(string $from, string $to): array => ['psalm.xml' => \str_replace($from, $to, self::CONFIG)];

        yield 'issue handler' => [$config('<issueHandlers/>', '<issueHandlers><InvalidCast errorLevel="suppress"/></issueHandlers>'), 'config', true];
        yield 'issue handler for a directory' => [
            $config(
                '<issueHandlers/>',
                '<issueHandlers><InvalidCast><errorLevel type="info"><directory name="src"/></errorLevel></InvalidCast></issueHandlers>',
            ),
            'config',
            true,
        ];
        yield 'higher error level' => [$config('errorLevel="1"', 'errorLevel="3"'), 'config', true];
        yield 'lower type coverage' => [$config('minTypeCoverage="100"', 'minTypeCoverage="90"'), 'config', true];
        yield 'ignored directory' => [$config('<ignoreFiles>', '<ignoreFiles><directory name="src/Old"/>'), 'config', true];
        yield 'taint analysis off' => [$config('errorLevel="1"', 'errorLevel="1" runTaintAnalysis="false"'), 'config', true];
        yield 'baseline entry' => [
            ['psalm-baseline.xml' => \str_replace('<code>$a</code>', '<code>$a</code><code>$b</code>', self::BASELINE)],
            'config',
            true,
        ];
        yield 'new baseline' => [['other-baseline.xml' => self::BASELINE], 'config', true];
    }

    /** @param array<string, string|null> $files */
    #[Test]
    #[DataProvider('innocent')]
    public function an_innocent_change_is_not_reported(array $files): void
    {
        $this->commit($files);

        $this->assertSame([], $this->findings());
    }

    /** @return iterable<string, array{array<string, string|null>}> */
    public static function innocent(): iterable
    {
        yield 'moved suppression' => [[
            'src/A.php' => null,
            'src/Moved.php' => "<?php\n\n\n/** @psalm-suppress MixedAssignment */\n\$a = b();\n",
        ]];
        yield 'mention in prose' => [['src/B.php' => "<?php\n// Reads the `@psalm-suppress Foo` tag.\n"]];
        yield 'mention in a string' => [['src/B.php' => "<?php\n\$tag = '/** @psalm-suppress ' . \$rule;\n"]];
        yield 'fixture of a test' => [['tests/psalm/default/fixtures/a.php' => "<?php\n/** @psalm-suppress MixedAssignment */\n"]];
        yield 'renamed test' => [['tests/Unit/ATest.php' => null, 'tests/Unit/BTest.php' => "<?php\n"]];
        yield 'stricter config' => [['psalm.xml' => \str_replace('<directory name="vendor"/>', '', self::CONFIG)]];
        yield 'smaller baseline' => [['psalm-baseline.xml' => '<files/>']];
    }

    #[Test]
    public function a_warning_carries_nothing_from_the_changed_line(): void
    {
        $this->commit(['src/B.php' => "<?php\n/** @psalm-suppress TaintedInput ::error::injected */\n"]);

        \preg_match_all('/^::.*$/m', $this->check(), $commands);

        $this->assertSame(
            ['::warning file=src/B.php,line=2,title=Silence check::New suppression. Fix the cause, or suppress only the exact issue and write the reason behind its name.'],
            $commands[0],
        );
    }

    /** @return list<array{kind: string, warn: bool, ...}> */
    private function findings(): array
    {
        /** @var list<array{kind: string, warn: bool, ...}> */
        return \json_decode($this->check('--json'), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function check(string ...$options): string
    {
        return $this->execute([\PHP_BINARY, \dirname(__DIR__, 3) . '/bin/ci/silence-check.php', 'HEAD~1', ...$options]);
    }

    /** @param array<string, string|null> $files null deletes the file */
    private function commit(array $files): void
    {
        foreach ($files as $file => $contents) {
            $path = $this->repository . '/' . $file;
            if ($contents === null) {
                \unlink($path);
                continue;
            }

            if (!\is_dir(\dirname($path))) {
                \mkdir(\dirname($path), 0o777, true);
            }

            \file_put_contents($path, $contents);
        }

        $this->execute(['git', 'add', '-A']);
        $this->execute([
            'git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'c',
        ]);
    }

    /** @param list<string> $command */
    private function execute(array $command): string
    {
        $process = \proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->repository,
            // Without GITHUB_STEP_SUMMARY, which CI sets, the script reports to stdout.
            ['PATH' => (string) \getenv('PATH')],
        );
        $this->assertIsResource($process);
        $output = (string) \stream_get_contents($pipes[1]);
        $errors = (string) \stream_get_contents($pipes[2]);
        $this->assertSame(0, \proc_close($process), $errors);

        return $output;
    }
}
