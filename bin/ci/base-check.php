<?php

declare(strict_types=1);

/**
 * Check that the tests of a `fix` or `feat` pull request notice its change: run the test files it adds or changes
 * against `src/` and `stubs/` of the base branch, where at least one test has to fail.
 *
 * Usage (from the repository root, with a clean checkout of the pull request):
 *   PR_TITLE='fix(eloquent): ...' php bin/ci/base-check.php <base-ref>
 *
 * One failing test is enough, because a test that asserts "no issue" for the shapes a handler declines passes on both
 * sides by design. Tests the pull request leaves alone pass on the base branch, so a failure comes from its change. A
 * crash of a unit test counts as a failure too: it may use a class that only the pull request has. A type test that
 * psalm-tester could not check proves nothing: Psalm may have crashed for another reason. The same goes for every type
 * test of a suite whose run is not about this plugin and these files.
 *
 * Advisory: reports to $GITHUB_STEP_SUMMARY (stdout without it) and as a warning annotation. Restores `src/` and
 * `stubs/` afterwards. Exit codes: 0 = checked or nothing to check, 2 = usage error or a failed git command.
 */

const SOURCE_PATHS = ['src', 'stubs'];
const SUITE_FIXTURE = '~^tests/psalm/[^/]+/fixtures/.+\.php$~';

/**
 * The problems of a suite that make the verdicts of all its files worthless, although psalm-tester keeps them. The other
 * kinds are about a single file or a missing expectation, and leave a failure of another file real.
 */
const INVALIDATING_PROBLEMS = ['no_evidence', 'changed', 'plugin_not_loaded'];

/** @param list<string> $arguments */
function git(array $arguments): string
{
    $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w']], $pipes);
    $output = $process === false ? '' : (string) stream_get_contents($pipes[1]);
    if ($process === false || proc_close($process) !== 0) {
        fwrite(STDERR, 'base-check: git ' . implode(' ', $arguments) . " failed\n");
        exit(2);
    }

    return trim($output);
}

/**
 * @param list<string> $arguments
 * @return array<string, 'passed'|'failed'|'skipped'> empty when PHPUnit ran no test
 */
function runPhpunit(array $arguments): array
{
    $log = (string) tempnam(sys_get_temp_dir(), 'base-check-');
    $command = [PHP_BINARY, 'vendor/bin/phpunit', '--no-progress', '--log-junit', $log, ...$arguments];
    $process = proc_open($command, [1 => STDERR, 2 => STDERR], $pipes);
    if ($process !== false) {
        proc_close($process);
    }

    $xml = @simplexml_load_file($log);
    unlink($log);

    $results = [];
    foreach ($xml === false ? [] : ($xml->xpath('//testcase') ?: []) as $test) {
        $name = $test['class'] . '::' . $test['name'];
        $results[$name] = match (true) {
            isset($test->failure) || isset($test->error) => 'failed',
            isset($test->skipped) => 'skipped',
            default => 'passed',
        };
    }

    return $results;
}

/**
 * Analyses the whole suite of each fixture: a run of single fixtures leaves an expectation in a trait or of an unused
 * suppression unchecked, which would count as a failure on any branch.
 *
 * @param list<string> $fixtures
 * @return array<string, 'passed'|'failed'|'skipped'|'unchecked'> empty when psalm-tester gave no report
 */
function runSuites(array $fixtures): array
{
    $process = proc_open(
        [PHP_BINARY, 'vendor/bin/psalm-tester', 'run', '--format=json', '--whole-suite', ...$fixtures],
        [1 => ['pipe', 'w'], 2 => STDERR],
        $pipes,
        null,
        // As in the `psalm-tester` script of composer.json.
        ['COMPOSER' => 'composer.fixture.json', 'ASSET_URL' => '(null)'] + getenv(),
    );
    $output = $process === false ? '' : (string) stream_get_contents($pipes[1]);
    if ($process !== false) {
        proc_close($process);
    }

    $results = [];
    foreach (json_decode($output, true)['suites'] ?? [] as $suite) {
        $isInvalid = array_intersect(array_column($suite['problems'], 'kind'), INVALIDATING_PROBLEMS) !== [];
        foreach ($suite['files'] as $file) {
            if (in_array($file['file'], $fixtures, true)) {
                $results[$file['file']] = match (true) {
                    $file['verdict'] === 'skipped' => 'skipped',
                    $isInvalid => 'unchecked',
                    $file['verdict'] === 'pass' => 'passed',
                    $file['verdict'] === 'fail' => 'failed',
                    default => 'unchecked',
                };
            }
        }
    }

    return $results;
}

function report(string $markdown): void
{
    $summary = getenv('GITHUB_STEP_SUMMARY');
    if (is_string($summary) && $summary !== '') {
        file_put_contents($summary, $markdown . "\n", FILE_APPEND);
    } else {
        echo $markdown, "\n";
    }
}

function warn(string $message): void
{
    echo "::warning title=Base check::{$message}\n";
    report("### Base check: look at the tests\n\n{$message}\n");
}

if ($argc !== 2) {
    fwrite(STDERR, "Usage: PR_TITLE='fix: ...' php bin/ci/base-check.php <base-ref>\n");
    exit(2);
}

if (preg_match('/^(fix|feat)(\(.+?\))?!?:/', (string) getenv('PR_TITLE')) !== 1) {
    report('Base check skipped: only `fix` and `feat` pull requests change what a test can see.');
    exit(0);
}

$base = git(['merge-base', $argv[1], 'HEAD']);

if (git(['diff', '--name-only', $base, 'HEAD', '--', ...SOURCE_PATHS]) === '') {
    report('Base check skipped: no change to `src/` or `stubs/`.');
    exit(0);
}

if (git(['status', '--porcelain', '--', ...SOURCE_PATHS]) !== '') {
    fwrite(STDERR, "base-check: commit or stash the changes in src/ and stubs/ first\n");
    exit(2);
}

$fixtures = [];
$unitTests = [];
foreach (explode("\n", git(['diff', '--name-only', '--diff-filter=d', $base, 'HEAD', '--', 'tests'])) as $file) {
    if (preg_match(SUITE_FIXTURE, $file) === 1) {
        $fixtures[] = $file;
    } elseif (str_starts_with($file, 'tests/Unit/') && str_ends_with($file, 'Test.php')) {
        $unitTests[] = $file;
    }
}

if ($fixtures === [] && $unitTests === []) {
    warn('This pull request changes `src/` or `stubs/`, but adds or changes no type test and no unit test.');
    exit(0);
}

try {
    // Unlike `git checkout <ref> -- <path>`, this also removes the files the pull request adds.
    git(['restore', '--source', $base, '--worktree', '--', ...SOURCE_PATHS]);

    $results = [
        ...($fixtures === [] ? [] : runSuites($fixtures)),
        ...($unitTests === [] ? [] : runPhpunit($unitTests)),
    ];
} finally {
    git(['restore', '--source', 'HEAD', '--worktree', '--', ...SOURCE_PATHS]);
}

$failed = array_keys($results, 'failed', true);
$passed = array_keys($results, 'passed', true);
$unchecked = array_keys($results, 'unchecked', true);

if ($failed !== []) {
    report(sprintf(
        "### Base check: passed\n\n%d of %d tests in the changed test files fail without this change:\n\n%s\n%s",
        count($failed),
        count($failed) + count($passed) + count($unchecked),
        implode("\n", array_map(static fn(string $name): string => "- `{$name}`", array_slice($failed, 0, 20))),
        $unchecked === [] ? '' : sprintf("\n%d type tests could not be checked there.\n", count($unchecked)),
    ));
} elseif ($unchecked !== []) {
    warn(sprintf(
        'Inconclusive: psalm-tester could not check %d of the changed type tests on the base branch (%d other tests passed),'
            . ' so none proves this change to `src/` and `stubs/`. See the job log.',
        count($unchecked),
        count($passed),
    ));
} elseif ($passed !== []) {
    warn(sprintf(
        'No test in the changed test files fails without this change to `src/` and `stubs/` (%d passed), so none proves'
            . ' it. Add a test that fails on the base branch.',
        count($passed),
    ));
} else {
    warn('No changed test ran on the base branch: all were skipped, or the test runner did not start. See the job log.');
}
