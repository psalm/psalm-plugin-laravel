<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Ci;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Runs `bin/ci/base-check.php` in a throwaway repository with a fake PHPUnit. A gate that never warns looks exactly
 * like a pull request with good tests.
 */
final class BaseCheckTest extends TestCase
{
    /** Reports one test, which fails when its file contains "needs the fix" and `src/` does not have it. */
    private const FAKE_PHPUNIT = <<<'PHP'
        <?php
        $log = $argv[array_search('--log-junit', $argv, true) + 1];
        $test = (string) file_get_contents('tests/Unit/FooTest.php');
        $red = str_contains($test, 'needs the fix') && !is_file('src/Added.php');
        $verdict = str_contains($test, 'skipped') ? '<skipped/>' : ($red ? '<failure/>' : '');
        file_put_contents($log, "<testsuites><testcase class='FooTest' name='foo'>{$verdict}</testcase></testsuites>");
        PHP;

    /**
     * The JSON report of one suite. A fixture fails like the fake PHPUnit's test, or Psalm crashes on it. One with
     * "problem: <kind>" gives its suite that problem, which leaves the verdicts of the files as they are.
     */
    private const FAKE_PSALM_TESTER = <<<'PHP'
        <?php
        $files = $problems = [];
        foreach (array_slice($argv, array_search('--whole-suite', $argv, true) + 1) as $fixture) {
            $contents = (string) file_get_contents($fixture);
            $red = str_contains($contents, 'needs the fix') && !is_file('src/Added.php');
            $files[] = [
                'file' => $fixture,
                'verdict' => $red ? (str_contains($contents, 'crash') ? 'unchecked' : 'fail') : 'pass',
            ];
            if (preg_match('/problem: (\w+)/', $contents, $match) === 1) {
                $problems[] = ['kind' => $match[1], 'verdict' => 'unchecked'];
            }
        }
        echo json_encode(['suites' => [['problems' => $problems, 'files' => $files]]]);
        PHP;

    private string $repository;

    #[\Override]
    protected function setUp(): void
    {
        $this->repository = \sys_get_temp_dir() . '/base-check-test-' . \bin2hex(\random_bytes(6));
        \mkdir($this->repository . '/vendor/bin', 0o777, true);
        $this->write('vendor/bin/phpunit', self::FAKE_PHPUNIT);
        $this->write('vendor/bin/psalm-tester', self::FAKE_PSALM_TESTER);
        $this->write('src/Existing.php', 'base');
        $this->write('stubs/a.phpstub', 'base');
        $this->write('tests/Unit/FooTest.php', 'base');
        $this->execute(['git', 'init', '-q']);
        $this->commit();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->execute(['rm', '-rf', $this->repository]);
    }

    #[Test]
    public function a_test_that_fails_without_the_change_passes_the_check(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/Unit/FooTest.php', 'needs the fix');

        $output = $this->check('fix(eloquent): handle foo');

        $this->assertStringContainsString('1 of 1 tests', $output);
        $this->assertStringNotContainsString('::warning', $output);
    }

    #[Test]
    public function a_test_that_passes_without_the_change_is_reported(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/Unit/FooTest.php', 'asserts nothing about the fix');

        $this->assertStringContainsString('fails without this change', $this->check('feat!: add foo'));
    }

    #[Test]
    public function a_suite_fixture_that_fails_without_the_change_passes_the_check(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/psalm/default/fixtures/Foo.php', 'needs the fix');

        $output = $this->check('fix(eloquent): handle foo');

        $this->assertStringContainsString('`tests/psalm/default/fixtures/Foo.php`', $output);
        $this->assertStringNotContainsString('::warning', $output);
    }

    #[Test]
    public function a_suite_fixture_that_passes_without_the_change_is_reported(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/psalm/default/fixtures/Foo.php', 'asserts nothing about the fix');

        $this->assertStringContainsString('fails without this change', $this->check('fix: handle foo'));
    }

    #[Test]
    public function a_suite_fixture_that_could_not_be_checked_proves_nothing(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/psalm/default/fixtures/Foo.php', 'needs the fix, crash');

        $output = $this->check('fix: handle foo');

        $this->assertStringContainsString('::warning title=Base check::Inconclusive', $output);
        $this->assertStringNotContainsString('Base check: passed', $output);
    }

    #[Test]
    #[TestWith(['no_evidence'])]
    #[TestWith(['changed'])]
    #[TestWith(['plugin_not_loaded'])]
    public function a_failure_in_an_invalid_run_of_the_suite_proves_nothing(string $problem): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/psalm/default/fixtures/Foo.php', 'needs the fix');
        $this->write('tests/psalm/default/fixtures/Other.php', "problem: {$problem}");

        $output = $this->check('fix: handle foo');

        $this->assertStringContainsString('::warning title=Base check::Inconclusive', $output);
        $this->assertStringNotContainsString('Base check: passed', $output);
    }

    #[Test]
    public function a_failure_counts_although_another_fixture_could_not_be_checked(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/psalm/default/fixtures/Foo.php', 'needs the fix');
        $this->write('tests/psalm/default/fixtures/Other.php', 'needs the fix, crash, problem: unchecked_outside');

        $output = $this->check('fix: handle foo');

        $this->assertStringContainsString('1 of 2 tests', $output);
        $this->assertStringContainsString('1 type tests could not be checked', $output);
        $this->assertStringNotContainsString('::warning', $output);
    }

    #[Test]
    public function a_change_without_a_test_is_reported(): void
    {
        $this->write('stubs/a.phpstub', 'fix');

        $this->assertStringContainsString('no type test and no unit test', $this->check('fix: handle foo'));
    }

    #[Test]
    public function skipped_tests_prove_nothing(): void
    {
        $this->write('src/Added.php', 'fix');
        $this->write('tests/Unit/FooTest.php', 'skipped');

        $this->assertStringContainsString('No changed test ran', $this->check('fix: handle foo'));
    }

    #[Test]
    public function a_refactoring_is_not_checked(): void
    {
        $this->write('src/Added.php', 'moved');
        $this->write('tests/Unit/FooTest.php', 'asserts nothing about the fix');

        $this->assertStringNotContainsString('::warning', $this->check('refactor: move foo'));
    }

    /** Also checks that the script leaves the pull request's source in place. */
    private function check(string $title): string
    {
        $this->commit();
        $output = $this->execute([\PHP_BINARY, \dirname(__DIR__, 3) . '/bin/ci/base-check.php', 'HEAD~1'], $title);
        $this->assertSame('', $this->execute(['git', 'status', '--porcelain']));

        return $output;
    }

    private function write(string $file, string $contents): void
    {
        $path = $this->repository . '/' . $file;
        if (!\is_dir(\dirname($path))) {
            \mkdir(\dirname($path), 0o777, true);
        }

        \file_put_contents($path, $contents);
    }

    private function commit(): void
    {
        $this->execute(['git', 'add', '-A']);
        $this->execute([
            'git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'c',
        ]);
    }

    /** @param list<string> $command */
    private function execute(array $command, string $title = ''): string
    {
        $process = \proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->repository,
            // Without GITHUB_STEP_SUMMARY, which CI sets, the script reports to stdout.
            ['PATH' => (string) \getenv('PATH'), 'PR_TITLE' => $title],
        );
        $this->assertIsResource($process);
        $output = (string) \stream_get_contents($pipes[1]);
        $errors = (string) \stream_get_contents($pipes[2]);
        $this->assertSame(0, \proc_close($process), $errors);

        return $output;
    }
}
