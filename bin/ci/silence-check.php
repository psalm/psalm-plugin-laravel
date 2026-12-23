<?php

declare(strict_types=1);

/**
 * List what a change silences instead of fixing: new suppressions, taint escapes, skipped or deleted tests, looser
 * Psalm configs and grown baselines.
 *
 * Usage (from the repository root):
 *   php bin/ci/silence-check.php <base-ref>          # job summary (stdout without $GITHUB_STEP_SUMMARY) + warnings
 *   php bin/ci/silence-check.php <base-ref> --json   # [{kind, file, line, text, warn}], for scripts
 *
 * `warn` marks what needs an answer in review: a suppression without a reason behind the issue names, one that hides
 * every taint issue, a looser config, a grown baseline. The rest is listed only, because it is often right: an escape
 * can be how the Laravel method works, and a test goes away with its feature. A line that the change only moves is not
 * new. Type tests and fixtures are not read for annotations, since suppressions are what some of them test.
 *
 * Exit codes: 0 = checked, 2 = usage error or a failed git command.
 */

/** @param list<string> $arguments */
function git(array $arguments, bool $mayFail = false): string
{
    $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w'], 2 => $mayFail ? ['file', '/dev/null', 'w'] : STDERR], $pipes);
    $output = $process === false ? '' : (string) stream_get_contents($pipes[1]);
    if (($process === false || proc_close($process) !== 0) && !$mayFail) {
        fwrite(STDERR, 'silence-check: git ' . implode(' ', $arguments) . " failed\n");
        exit(2);
    }

    return $output;
}

/** @return array{kind: string, warn: bool}|null */
function classify(string $line, string $file): ?array
{
    $isTest = str_starts_with($file, 'tests/');

    // The tag at the start of a comment line, not a mention of it in prose or in a string.
    if (!$isTest && preg_match('~^\s*(?:/\*\*|\*|//|#|\{\{--)?\s*@psalm-suppress\s+(.*?)\s*(?:\*/|--\}\})?\s*$~', $line, $match) === 1) {
        preg_match('/^\w+(?:\s*,\s*\w+)*/', $match[1], $issues);
        $reason = trim(substr($match[1], strlen($issues[0] ?? '')), " \t-:,.");
        $hidesAllTaint = preg_match('/\b(?:TaintedInput|all)\b/', $issues[0] ?? '') === 1;

        return ['kind' => 'suppression', 'warn' => $reason === '' || $hidesAllTaint];
    }

    return match (true) {
        !$isTest && preg_match('~^\s*(?:/\*\*|\*)\s*@psalm-taint-escape\s~', $line) === 1
            => ['kind' => 'taint escape', 'warn' => false],
        !$isTest && preg_match('~@phpstan-ignore~', $line) === 1 => ['kind' => 'suppression', 'warn' => true],
        $isTest && preg_match('/\bmarkTest(?:Skipped|Incomplete)\(/', $line) === 1
            => ['kind' => 'skipped test', 'warn' => false],
        default => null,
    };
}

/**
 * What a Psalm config or baseline lets through, as counted statements that can be compared between two versions.
 *
 * @return array<string, int>
 */
function allowances(string $xml): array
{
    $document = new DOMDocument();
    if ($xml === '' || !@$document->loadXML($xml)) {
        return [];
    }

    $xpath = new DOMXPath($document);
    $allowed = [];
    foreach ($xpath->query('//*[local-name()="issueHandlers"]//*[@errorLevel="info" or @errorLevel="suppress"]') ?: [] as $node) {
        assert($node instanceof DOMElement);
        $allowed["{$node->localName}: {$node->getAttribute('errorLevel')}"] = 1;
    }

    foreach ($xpath->query('//*[local-name()="errorLevel"][@type="info" or @type="suppress"]/*[@name]') ?: [] as $target) {
        assert($target instanceof DOMElement && $target->parentNode instanceof DOMElement);
        $level = $target->parentNode;
        $allowed["{$level->parentNode?->localName}: {$level->getAttribute('type')} in {$target->getAttribute('name')}"] = 1;
    }

    foreach ($xpath->query('/*[local-name()="psalm"]/*[local-name()="projectFiles"]/*[local-name()="ignoreFiles"]/*[@name]') ?: [] as $node) {
        assert($node instanceof DOMElement);
        $allowed['ignored files: ' . $node->getAttribute('name')] = 1;
    }

    $root = $document->documentElement;
    if ($root?->localName === 'psalm') {
        $allowed['errorLevel'] = (int) ($root->getAttribute('errorLevel') ?: 2);
        $allowed['untyped expressions allowed, in percent'] = 100 - (int) $root->getAttribute('minTypeCoverage');
        foreach (['findUnusedCode', 'runTaintAnalysis'] as $attribute) {
            $allowed["{$attribute}=\"false\""] = $root->getAttribute($attribute) === 'false' ? 1 : 0;
        }
    }

    // Baseline: <files><file src="..."><Issue><code>...</code></Issue></file></files>
    foreach ($xpath->query('/*[local-name()="files"]/*[local-name()="file"]/*/*[local-name()="code"]') ?: [] as $node) {
        $issue = 'baseline entries of ' . $node->parentNode?->localName;
        $allowed[$issue] = ($allowed[$issue] ?? 0) + 1;
    }

    return $allowed;
}

/**
 * @return list<array{kind: string, file: string, line: int, text: string, warn: bool}>
 */
function findings(string $base): array
{
    $findings = [];
    $removed = [];
    $file = '';
    $line = 0;

    foreach (explode("\n", git(['diff', '--no-color', '--no-ext-diff', '--no-renames', '-U0', $base, 'HEAD', '--', '*.php', '*.phpstub'])) as $row) {
        if (str_starts_with($row, '+++ ')) {
            $file = preg_replace('~^\+\+\+ (?:b/)?~', '', $row) ?? '';
        } elseif (preg_match('/^@@ -\S+ \+(\d+)/', $row, $match) === 1) {
            $line = (int) $match[1];
        } elseif (str_starts_with($row, '-') && !str_starts_with($row, '--- ')) {
            $text = trim(substr($row, 1));
            $removed[$text] = ($removed[$text] ?? 0) + 1;
        } elseif (str_starts_with($row, '+')) {
            $text = trim(substr($row, 1));
            $class = classify($text, $file);
            if ($class !== null) {
                $findings[] = ['kind' => $class['kind'], 'file' => $file, 'line' => $line, 'text' => $text, 'warn' => $class['warn']];
            }

            $line++;
        }
    }

    $new = [];
    foreach ($findings as $finding) {
        if (($removed[$finding['text']] ?? 0) > 0) {
            $removed[$finding['text']]--;
        } else {
            $new[] = $finding;
        }
    }

    foreach (array_filter(explode("\n", git(['diff', '--name-only', '--no-renames', $base, 'HEAD', '--', '*.xml', '*.xml.dist']))) as $config) {
        if (str_contains($config, '/Fixtures/')) {
            continue;
        }

        $before = git(['show', "{$base}:{$config}"], mayFail: true);
        // A config or baseline that is new has nothing to be compared with, but a new baseline hides all it lists.
        $old = allowances($before);
        foreach (allowances(git(['show', "HEAD:{$config}"], mayFail: true)) as $what => $count) {
            $grown = $count > ($old[$what] ?? 0);
            if ($grown && ($before !== '' || str_starts_with($what, 'baseline'))) {
                $text = $count > 1 || isset($old[$what]) ? sprintf('%s: %d -> %d', $what, $old[$what] ?? 0, $count) : $what;
                $new[] = ['kind' => 'config', 'file' => $config, 'line' => 1, 'text' => $text, 'warn' => true];
            }
        }
    }

    $deleted = git(['diff', '--name-only', '--diff-filter=D', '-M', $base, 'HEAD', '--', 'tests/*.phpt', 'tests/*Test.php', 'tests/psalm/*/fixtures/*.php']);
    foreach (array_filter(explode("\n", $deleted)) as $test) {
        $new[] = ['kind' => 'deleted test', 'file' => $test, 'line' => 1, 'text' => basename($test), 'warn' => false];
    }

    return $new;
}

$json = in_array('--json', $argv, true);
$arguments = array_values(array_diff(array_slice($argv, 1), ['--json']));
if (count($arguments) !== 1) {
    fwrite(STDERR, "Usage: php bin/ci/silence-check.php <base-ref> [--json]\n");
    exit(2);
}

$findings = findings(trim(git(['merge-base', $arguments[0], 'HEAD'])));

if ($json) {
    echo json_encode($findings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
    exit(0);
}

$markdown = $findings === [] ? "Silence check: nothing new is silenced.\n" : "### Silence check\n\n| | Kind | Where | What |\n|---|---|---|---|\n";
foreach ($findings as $finding) {
    $text = str_replace(['|', '`'], ['\|', "'"], $finding['text']);
    $markdown .= sprintf("| %s | %s | `%s:%d` | `%s` |\n", $finding['warn'] ? 'warning' : 'listed', $finding['kind'], $finding['file'], $finding['line'], $text);
    if ($finding['warn']) {
        // The message must stay on one line and free of the data of the change, which could hold a workflow command.
        printf(
            "::warning file=%s,line=%d,title=Silence check::%s\n",
            strtr($finding['file'], ['%' => '%25', ',' => '%2C', ':' => '%3A']),
            $finding['line'],
            $finding['kind'] === 'config'
                ? 'This config or baseline lets more issues through than before. Fix the cause, or explain it in the pull request.'
                : 'New suppression. Fix the cause, or suppress only the exact issue and write the reason behind its name.',
        );
    }
}

$summary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summary) && $summary !== '') {
    file_put_contents($summary, $markdown, FILE_APPEND);
} else {
    echo $markdown;
}
