<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pins the parts of `bin/ci/delta-report.php` a PR reader acts on: which icon an app gets, when a badge turns red or
 * green, and that the Total row ignores apps that were not compared on both sides.
 */
final class DeltaReportTest extends TestCase
{
    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/delta-report-test-' . \bin2hex(\random_bytes(4));
        \mkdir($this->dir);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (\glob($this->dir . '/*/*') ?: [] as $file) {
            \unlink($file);
        }

        foreach (\glob($this->dir . '/*') ?: [] as $app) {
            \rmdir($app);
        }

        \rmdir($this->dir);
    }

    #[Test]
    public function an_app_is_iconed_by_which_side_lost_its_report(): void
    {
        $this->side('head-lost', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('head-lost', 'head', crash: true);
        $this->side('base-lost', 'base', crash: true);
        $this->side('base-lost', 'head', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('both-lost', 'base', crash: true);
        $this->side('both-lost', 'head', crash: true);
        \mkdir($this->dir . '/not-run');
        $this->side('fine', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('fine', 'head', issues: true, perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['fine', 'not-run', 'both-lost', 'base-lost', 'head-lost']);

        $this->assertStringStartsWith('## ❌ Types: unchanged · Performance: regressed', $report);
        // ❌ first, then 💥, then ✅; selection order inside a group.
        $this->assertSame(
            ['❌ head-lost', '💥 not-run', '💥 both-lost', '💥 base-lost', '✅ fine'],
            \array_map(static fn(string $row): string => \explode(' | ', $row)[0], \array_slice($this->tableRows($report), 0, 5)),
        );
    }

    #[Test]
    public function a_lost_base_alone_warns_without_failing(): void
    {
        $this->side('base-lost', 'base', crash: true);
        $this->side('base-lost', 'head', issues: true, perf: [10.0, 80.0, 100.0]);

        $this->assertStringStartsWith('## ⚠️ Types: not compared · Performance: not compared', $this->render(['base-lost']));
    }

    #[Test]
    public function an_app_without_a_crash_log_says_why_it_stopped(): void
    {
        $install = ['== 1000 installing dependencies', '== 1010 running composer update', '  - Downloading vendor/package'];
        $this->stopped('timed-out', $install, ['outcome' => 'cancelled', 'timeout_minutes' => 12, 'ended' => 1000 + 12 * 60 - 30]);
        $this->stopped('cancelled', $install, ['outcome' => 'cancelled', 'timeout_minutes' => 12, 'ended' => 1300]);
        $this->stopped('failed', ['== 1000 running composer update', 'Your requirements could not be resolved'], ['outcome' => 'failure', 'timeout_minutes' => 12, 'ended' => 1100]);
        $this->side('head-relink', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->stopped('head-relink', ['== 1000 analysing base-aaaa', '== 1100 relinking pr-bbbb with Composer'], ['outcome' => 'success', 'timeout_minutes' => 12, 'ended' => 1200]);
        \mkdir($this->dir . '/not-run');

        $report = $this->render(['timed-out', 'cancelled', 'failed', 'head-relink', 'not-run']);

        $this->assertStringContainsString('💥 timed-out: timed out after 12 min while running composer update', $report);
        $this->assertStringContainsString('💥 cancelled: cancelled while running composer update', $report);
        $this->assertStringContainsString('💥 failed: failed while running composer update', $report);
        $this->assertStringContainsString('❌ head-relink: head has no report, stopped while relinking pr-bbbb with Composer', $report);
        $this->assertStringContainsString('💥 not-run: not run', $report);
    }

    #[Test]
    public function a_crash_shows_its_cause_not_the_psalm_banner(): void
    {
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', crash: \implode("\n", [
            'Psalm crashed',
            'while analysing App\Http\ChildController::index() at app/Http/ChildController.php:38',
            'UnexpectedValueException: Cannot get method params for Illuminate\Database\Eloquent\Builder::grid',
            '  at vendor/vimeo/psalm/src/Psalm/Internal/Codebase/Methods.php:367',
            '#0 /home/runner/CallAnalyzer.php(566): Psalm\Internal\Codebase\Methods->getMethodParams()',
            '',
        ]));

        $report = $this->render(['app'], details: true);

        $this->assertStringContainsString(
            '**head crash**: `UnexpectedValueException: Cannot get method params for Illuminate\Database\Eloquent\Builder::grid'
            . ' (while analysing App\Http\ChildController::index() at app/Http/ChildController.php:38)`',
            $report,
        );
        $this->assertStringNotContainsString('`Psalm crashed`', $report);
    }

    #[Test]
    public function a_plugin_crash_keeps_its_context_and_ignores_deprecations_before_the_banner(): void
    {
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', crash: \implode("\n", [
            'PHP Deprecated:  Foo is deprecated in /a/vendor/x.php on line 9',
            'Psalm crashed, probably in plugin x/y',
            'while analysing App\Foo::bar() at app/Foo.php:7',
            'Uncaught TypeError: x in /a.php:3',
            'Stack trace:',
            '',
        ]));

        $this->assertStringContainsString(
            '**head crash**: `TypeError: x (probably in plugin x/y, while analysing App\Foo::bar() at app/Foo.php:7)`',
            $this->render(['app'], details: true),
        );
    }

    #[Test]
    public function a_crash_without_a_psalm_banner_drops_the_path_tail(): void
    {
        $this->side('app', 'base', crash: "PHP Fatal error:  Uncaught Error: Boom in /a/b.php:3\n");
        $this->side('app', 'head', crash: "Psalm crashed\n");
        // "Psalm crashed during startup" continues a PHP fatal message: not Psalm's headline.
        $this->side('startup', 'head', crash: "PHP Fatal error:  Uncaught RuntimeException: Analyzer subprocess failed\nPsalm crashed during startup in Command line code:1\nStack trace:\n");

        $report = $this->render(['app', 'startup'], details: true);

        $this->assertStringContainsString('**base crash**: `PHP Fatal error:  Uncaught Error: Boom`', $report);
        $this->assertStringContainsString('**head crash**: `Psalm crashed`', $report);
        $this->assertStringContainsString('**head crash**: `PHP Fatal error:  Uncaught RuntimeException: Analyzer subprocess failed`', $report);
    }

    #[Test]
    public function an_identical_crash_on_both_sides_is_printed_once(): void
    {
        $this->side('app', 'base', crash: "TypeError: nope\n");
        $this->side('app', 'head', crash: "TypeError: nope\n");

        $report = $this->render(['app'], details: true);

        $this->assertSame(1, \substr_count($report, 'crash**'));
        $this->assertStringContainsString('**base and head crash**: `TypeError: nope`', $report);
    }

    /**
     * @param array{float, float, float} $base wall, coverage, memory
     * @param array{float, float, float} $head
     */
    #[Test]
    #[DataProvider('badges')]
    public function badge_colors_follow_the_thresholds(array $base, array $head, ?string $wall, ?string $memory, ?string $coverage): void
    {
        $this->side('app', 'base', issues: true, perf: $base);
        $this->side('app', 'head', issues: true, perf: $head);

        $cells = \explode(' | ', $this->tableRows($this->render(['app']))[0]);

        foreach ([[$cells[1], $wall], [$cells[2], $memory], [\end($cells), $coverage]] as [$cell, $color]) {
            if ($color === null) {
                $this->assertStringNotContainsString('\color', $cell);
            } else {
                $this->assertStringContainsString('\color{' . $color . '}', $cell);
            }
        }
    }

    /** @return iterable<string, array{array{float, float, float}, array{float, float, float}, ?string, ?string, ?string}> */
    public static function badges(): iterable
    {
        // Both wall floors must be cleared: 3 s AND 10 %.
        yield 'wall exactly on both floors' => [[30.0, 80.0, 100.0], [33.0, 80.0, 100.0], 'red', null, null];
        yield 'wall 2.9 s is jitter' => [[10.0, 80.0, 100.0], [12.9, 80.0, 100.0], 'gray', null, null];
        yield 'wall 5 s but 5 % is jitter' => [[100.0, 80.0, 100.0], [105.0, 80.0, 100.0], 'gray', null, null];
        yield 'wall faster' => [[30.0, 80.0, 100.0], [20.0, 80.0, 100.0], 'green', null, null];
        yield 'memory exactly +5 % is gray' => [[10.0, 80.0, 100.0], [10.0, 80.0, 105.0], null, 'gray', null];
        yield 'memory +6 % is red' => [[10.0, 80.0, 100.0], [10.0, 80.0, 106.0], null, 'red', null];
        yield 'memory -6 % is green' => [[10.0, 80.0, 100.0], [10.0, 80.0, 94.0], null, 'green', null];
        yield 'coverage +0.004 is jitter' => [[10.0, 80.0, 100.0], [10.0, 80.004, 100.0], null, null, null];
        yield 'coverage +0.01 is green' => [[10.0, 80.0, 100.0], [10.0, 80.01, 100.0], null, null, 'green'];
        yield 'coverage -0.01 is red' => [[10.0, 80.0, 100.0], [10.0, 79.99, 100.0], null, null, 'red'];
    }

    #[Test]
    public function a_base_perf_json_without_peak_rss_renders_a_dash(): void
    {
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, null]);
        $this->side('app', 'head', issues: true, perf: [10.0, 80.0, 100.0]);

        $cells = \explode(' | ', $this->tableRows($this->render(['app']))[0]);

        $this->assertSame('100', $cells[2]);
    }

    #[Test]
    public function the_total_row_sums_only_apps_compared_on_both_sides(): void
    {
        $this->side('a', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('a', 'head', issues: true, perf: [11.0, 80.0, 100.0]);
        $this->side('b', 'base', issues: true, perf: [20.0, 80.0, 200.0]);
        $this->side('b', 'head', issues: true, perf: [21.0, 80.0, 200.0]);
        // Head crashed: its base figures must not enter the sums.
        $this->side('c', 'base', issues: true, perf: [500.0, 80.0, 900.0]);
        $this->side('c', 'head', crash: true);

        $rows = $this->tableRows($this->render(['a', 'b', 'c']));
        $cells = \explode(' | ', (string) \end($rows));

        $this->assertStringStartsWith('**Total**', $cells[0]);
        $this->assertStringStartsWith('32.0', $cells[1]);
        $this->assertStringStartsWith('300', $cells[2]);
    }

    #[Test]
    public function malformed_issue_types_and_levels_do_not_abort_or_inject_markup(): void
    {
        $issue = static fn(string $type, mixed $level): array => [
            'file_name' => 'a.php', 'line_from' => 1, 'line_to' => 1, 'column_from' => 1, 'column_to' => 2,
            'type' => $type, 'message' => 'm', 'error_level' => $level,
        ];
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [
            $issue('123', \PHP_INT_MAX),
            $issue("Evil|\r# Injected <b>x</b>", 3),
            $issue('RealType', 3),
        ], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['app']);

        $this->assertStringContainsString('(invalid type)', $report);
        $this->assertStringContainsString('| RealType |', $report);
        $this->assertStringNotContainsString('Injected', $report);
        $this->assertStringNotContainsString("\r", $report);
    }

    #[Test]
    public function a_taint_only_change_shows_in_the_heading_and_the_orange_taint_column_not_in_weighted(): void
    {
        $this->side('app', 'base', issues: [$this->issue('MixedAssignment', 1)], perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [
            $this->issue('MixedAssignment', 1),
            ...\array_map(fn(int $line): array => $this->issue('TaintedHtml', -2, $line), [10, 11, 12]),
        ], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['app']);
        $rows = $this->tableRows($report);
        $app = \explode(' | ', $rows[0]);
        $total = \explode(' | ', $rows[1]);

        $this->assertStringStartsWith('## ✅ Types: unchanged · Taint: +3 −0 · Performance: unchanged', $report);
        $this->assertStringStartsWith('4 ', $app[3]);
        $this->assertSame('1', $app[4]);
        $this->assertStringStartsWith('3 ', $app[5]);
        $this->assertStringContainsString('\color{orange}{\textsf{+3}}', $app[5]);
        $this->assertStringContainsString('\color{gray}{\textsf{-0}}', $app[5]);
        $this->assertStringContainsString('\color{orange}{\textsf{+3}}', $total[5]);
    }

    #[Test]
    public function removed_taint_issues_are_orange_too(): void
    {
        $this->side('app', 'base', issues: [$this->issue('TaintedSql', -2), $this->issue('TaintedHtml', -2, 2)], perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [$this->issue('TaintedSql', -2)], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['app']);
        $cell = \explode(' | ', $this->tableRows($report)[0])[5];

        $this->assertStringContainsString('Types: unchanged · Taint: +0 −1', $report);
        $this->assertStringContainsString('\color{orange}{\textsf{-1}}', $cell);
        $this->assertStringNotContainsString('green', $cell);
    }

    #[Test]
    public function weighted_counts_only_type_issues_when_taint_moves_too(): void
    {
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [
            $this->issue('InvalidArgument', 3, 1),
            $this->issue('InvalidArgument', 3, 2),
            $this->issue('TaintedHtml', -2, 3),
            $this->issue('TaintedSql', -2, 4),
        ], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['app']);
        $app = \explode(' | ', $this->tableRows($report)[0]);

        $this->assertStringStartsWith('## ✅ Types: increased · Taint: +2 −0 · Performance: unchanged', $report);
        $this->assertStringStartsWith('4 ', $app[3]);
        $this->assertStringStartsWith('6 ', $app[4]);
        $this->assertStringContainsString('\color{red}{\textsf{+6}}', $app[4]);
        $this->assertStringContainsString('**Weighted** 0 → 6 (+6): L3 +2', $report);
        $this->assertStringContainsString('**Taint** 0 → 2 (+2 −0)', $report);
    }

    #[Test]
    public function the_stub_location_in_a_message_does_not_make_an_issue_changed(): void
    {
        $message = static fn(string $location): string => "Detected the secret of decrypt ({$location}) compared";
        $issue = $this->issue('TaintedTimingComparison', 1);
        $this->side('app', 'base', issues: [['message' => $message('../../../plugin-base/stubs/common/helpers.phpstub:161:12')] + $issue], perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [['message' => $message('../../../plugin-pr/stubs/common/helpers.phpstub:170:12')] + $issue], perf: [10.0, 80.0, 100.0]);

        $this->assertStringNotContainsString('changed', $this->tableRows($this->render(['app']))[0]);
    }

    #[Test]
    public function a_strictness_check_weighs_one(): void
    {
        $this->side('app', 'base', issues: true, perf: [10.0, 80.0, 100.0]);
        $this->side('app', 'head', issues: [$this->issue('PossiblyUndefinedStringArrayOffset', -2)], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['app']);
        $app = \explode(' | ', $this->tableRows($report)[0]);

        $this->assertStringStartsWith('## ✅ Types: increased · Performance: unchanged', $report);
        $this->assertStringStartsWith('1 ', $app[4]);
        $this->assertStringContainsString('**Weighted** 0 → 1 (+1): feature +1', $report);
    }

    #[Test]
    public function the_dead_code_column_appears_only_when_unused_code_was_reported(): void
    {
        $this->side('plain', 'base', issues: [$this->issue('MixedAssignment', 1)], perf: [10.0, 80.0, 100.0]);
        $this->side('plain', 'head', issues: true, perf: [10.0, 80.0, 100.0]);

        $plain = $this->render(['plain']);

        $this->assertStringNotContainsString('Dead code |', $this->header($plain));
        $this->assertStringNotContainsString('Dead code:', $plain);

        $this->side('dead', 'base', issues: [$this->issue('UnusedMethod', -2, 1), $this->issue('PossiblyUnusedParam', -2, 2)], perf: [10.0, 80.0, 100.0]);
        $this->side('dead', 'head', issues: [
            $this->issue('UnusedMethod', -2, 1),
            $this->issue('UnusedClass', -2, 5),
            $this->issue('UnusedProperty', -2, 6),
        ], perf: [10.0, 80.0, 100.0]);

        $report = $this->render(['dead']);
        $cells = \explode(' | ', $this->tableRows($report)[0]);

        $this->assertStringContainsString('| Taint | Dead code | Coverage (%) |', $this->header($report));
        $this->assertStringStartsWith('## ✅ Types: unchanged · Dead code: +2 −1 · Performance: unchanged', $report);
        $this->assertSame('0', $cells[4]);
        $this->assertStringStartsWith('3 ', $cells[6]);
        $this->assertStringContainsString('\color{red}{\textsf{+2}}', $cells[6]);
        $this->assertStringContainsString('\color{green}{\textsf{-1}}', $cells[6]);
        $this->assertStringContainsString('**Dead code** 2 → 3 (+2 −1)', $report);
    }

    /** @return array<string, mixed> */
    private function issue(string $type, int $level, int $line = 1): array
    {
        return [
            'file_name' => 'a.php', 'line_from' => $line, 'line_to' => $line, 'column_from' => 1, 'column_to' => 2,
            'type' => $type, 'message' => 'm', 'error_level' => $level,
        ];
    }

    private function header(string $report): string
    {
        foreach (\explode("\n", $report) as $line) {
            if (\str_starts_with($line, '| App ')) {
                return $line;
            }
        }

        $this->fail('No table header');
    }

    /**
     * @param array{float, float, float|null}|null $perf wall, coverage, peak RSS
     */
    private function side(string $app, string $side, bool|array $issues = false, ?array $perf = null, bool|string $crash = false): void
    {
        $label = $side === 'base' ? 'base-aaaa' : 'pr-bbbb';
        @\mkdir($this->dir . '/' . $app);
        $prefix = "{$this->dir}/{$app}/{$app}-{$label}--";

        if ($issues !== false) {
            \file_put_contents($prefix . 'issues.json', \json_encode($issues === true ? [] : $issues, \JSON_THROW_ON_ERROR));
        }

        if ($perf !== null) {
            \file_put_contents($prefix . 'perf.json', \json_encode([
                'wall_seconds' => $perf[0],
                'type_coverage_pct' => $perf[1],
                'peak_rss_mb' => $perf[2],
            ], \JSON_THROW_ON_ERROR));
        }

        if ($crash !== false) {
            $stderr = \is_string($crash) ? $crash : "boom\n";
            \file_put_contents($prefix . 'crash.log', "=== x ===\n--- stderr ---\n{$stderr}--- stdout ---\n");
        }
    }

    /**
     * @param list<string> $setupLog
     * @param array<string, int|string> $job
     */
    private function stopped(string $app, array $setupLog, array $job): void
    {
        @\mkdir($this->dir . '/' . $app);
        \file_put_contents("{$this->dir}/{$app}/{$app}--setup.log", \implode("\n", $setupLog) . "\n");
        \file_put_contents("{$this->dir}/{$app}/{$app}--job.json", \json_encode($job, \JSON_THROW_ON_ERROR));
    }

    /** @param list<string> $apps */
    private function render(array $apps, bool $details = false): string
    {
        $process = \proc_open(
            [
                \PHP_BINARY,
                \dirname(__DIR__, 3) . '/bin/ci/delta-report.php',
                $this->dir,
                'base-aaaa',
                'pr-bbbb',
                '--apps=' . \implode(',', $apps),
                ...($details ? ['--details'] : []),
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        $stdout = (string) \stream_get_contents($pipes[1]);
        $stderr = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        $this->assertSame(0, \proc_close($process), $stderr);

        return $stdout;
    }

    /**
     * App rows and the Total row, as "| a | b |" lines with the outer pipes cut off.
     *
     * @return list<string>
     */
    private function tableRows(string $report): array
    {
        $rows = [];
        foreach (\explode("\n", $report) as $line) {
            if (\str_starts_with($line, '| ') && !\str_starts_with($line, '| App ')) {
                $rows[] = \substr($line, 2, -2);
            }
        }

        return $rows;
    }
}
