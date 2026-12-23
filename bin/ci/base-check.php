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
 * crash counts as a failure too: a unit test may use a class that only the pull request has.
 *
 * Advisory: reports to $GITHUB_STEP_SUMMARY (stdout without it) and as a warning annotation. Restores `src/` and
 * `stubs/` afterwards. Exit codes: 0 = checked or nothing to check, 2 = usage error or a failed git command.
 */

const SOURCE_PATHS = ['src', 'stubs'];
const PHPT_ROOT = 'tests/Type/tests/';
const SUITE_FIXTURE = '~^tests/psalm/[^/]+/fixtures/.+\.php$~';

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
        $name = preg_match('/ with data set "(.+\.phpt)"$/', (string) $test['name'], $match) === 1
            ? $match[1]
            : $test['class'] . '::' . $test['name'];
        $results[$name] = match (true) {
            isset($test->failure) || isset($test->error) => 'failed',
            isset($test->skipped) => 'skipped',
            default => 'passed',
        };
    }

    return $results;
}

/**
 * A scoped run: Psalm analyses only the given fixtures of the psalm-tester suites.
 *
 * @param list<string> $fixtures
 * @return array<string, 'passed'|'failed'|'skipped'> empty when psalm-tester gave no report
 */
function runSuites(array $fixtures): array
{
    $process = proc_open(
        [PHP_BINARY, 'vendor/bin/psalm-tester', 'run', '--format=json', ...$fixtures],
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
        foreach ($suite['files'] as $file) {
            if (in_array($file['file'], $fixtures, true)) {
                $results[$file['file']] = match ($file['verdict']) {
                    'pass' => 'passed',
                    'skipped' => 'skipped',
                    // An unchecked fixture is the crash case: the base branch cannot analyse it.
                    default => 'failed',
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

$phpts = [];
$fixtures = [];
$unitTests = [];
foreach (explode("\n", git(['diff', '--name-only', '--diff-filter=d', $base, 'HEAD', '--', 'tests'])) as $file) {
    if (str_starts_with($file, PHPT_ROOT) && str_ends_with($file, '.phpt')) {
        $phpts[] = preg_quote(substr($file, strlen(PHPT_ROOT)), '/');
    } elseif (preg_match(SUITE_FIXTURE, $file) === 1) {
        $fixtures[] = $file;
    } elseif (str_starts_with($file, 'tests/Unit/') && str_ends_with($file, 'Test.php')) {
        $unitTests[] = $file;
    }
}

if ($phpts === [] && $fixtures === [] && $unitTests === []) {
    warn('This pull request changes `src/` or `stubs/`, but adds or changes no type test and no unit test.');
    exit(0);
}

try {
    // Unlike `git checkout <ref> -- <path>`, this also removes the files the pull request adds.
    git(['restore', '--source', $base, '--worktree', '--', ...SOURCE_PATHS]);

    $results = [
        ...($phpts === [] ? [] : runPhpunit([
            'tests/Type',
            '--filter',
            '/ with data set "(?:' . implode('|', $phpts) . ')"$/',
        ])),
        ...($fixtures === [] ? [] : runSuites($fixtures)),
        ...($unitTests === [] ? [] : runPhpunit($unitTests)),
    ];
} finally {
    git(['restore', '--source', 'HEAD', '--worktree', '--', ...SOURCE_PATHS]);
}

$failed = array_keys($results, 'failed', true);
$passed = array_keys($results, 'passed', true);

if ($failed !== []) {
    report(sprintf(
        "### Base check: passed\n\n%d of %d tests in the changed test files fail without this change:\n\n%s\n",
        count($failed),
        count($failed) + count($passed),
        implode("\n", array_map(static fn(string $name): string => "- `{$name}`", array_slice($failed, 0, 20))),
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
