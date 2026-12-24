<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the flag half of `bin/ci/delta-select-apps.php`: `/psalm-delta` comments are untrusted, and the flags
 * it emits run PR code in CI, so only flags declared in the registry, or a `--plugin-option` within a shell-safe
 * charset, may reach the output.
 */
final class DeltaSelectAppsTest extends TestCase
{
    private const SHA = '0123456789abcdef0123456789abcdef01234567';

    private const REGISTRY = [
        'groups' => ['default' => 'Baseline', 'blade' => 'Blade-heavy apps'],
        'flags' => ['--blade' => 'Blade on', '--no-blade' => 'Blade off', '--opt=camelKey=x' => 'Mixed case'],
        'apps' => [
            ['name' => 'alpha', 'ref' => self::SHA, 'groups' => ['default']],
            ['name' => 'beta', 'ref' => self::SHA, 'groups' => ['blade']],
            ['name' => 'gamma', 'ref' => self::SHA, 'groups' => []],
        ],
    ];

    #[Test]
    #[DataProvider('runs')]
    public function a_run_carries_the_declared_flags_in_comment_order(string $selector, string $apps, string $flags): void
    {
        $selection = $this->select(self::REGISTRY, $selector);

        $this->assertSame('run', $selection['status']);
        $this->assertSame($apps, $selection['apps_csv']);
        $this->assertSame($flags, $selection['flags']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function runs(): iterable
    {
        yield 'group plus flag' => ['blade --blade', 'alpha,beta', '--blade'];
        yield 'flag alone keeps default' => ['--blade', 'alpha', '--blade'];
        yield 'all plus flag' => ['all --no-blade', 'alpha,beta,gamma', '--no-blade'];
        // A later override wins in psalm-laravel analyze, so the order must survive.
        yield 'order preserved' => ['--no-blade blade --blade', 'alpha,beta', '--no-blade --blade'];
        // Plugin option keys are camelCase, so only names and groups are case-folded.
        yield 'flag case kept' => ['BLADE --opt=camelKey=x', 'alpha,beta', '--opt=camelKey=x'];
        yield 'undeclared plugin option' => [
            'blade --blade --plugin-option=modelProperties.columnFallback=none',
            'alpha,beta',
            '--blade --plugin-option=modelProperties.columnFallback=none',
        ];
    }

    #[Test]
    #[DataProvider('changedFiles')]
    public function a_bare_run_adds_what_the_registry_declares_for_the_changed_files(
        string $selector,
        string $files,
        string $apps,
        string $label,
        string $flags,
    ): void {
        $registry = self::REGISTRY + ['paths' => ['src/Blade/*' => 'blade --blade', 'stubs/*/View/*' => 'gamma']];
        $list = (string) \tempnam(\sys_get_temp_dir(), 'delta-files-');
        \file_put_contents($list, $files);

        try {
            $selection = $this->select($registry, $selector, ['CHANGED_FILES' => $list]);
        } finally {
            \unlink($list);
        }

        $this->assertSame('run', $selection['status']);
        $this->assertSame([$apps, $label, $flags], [$selection['apps_csv'], $selection['label'], $selection['flags']]);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function changedFiles(): iterable
    {
        yield 'nested file adds group and flag' => ['', "README.md\nsrc/Blade/Parser/A.php\n", 'alpha,beta', 'default + blade', '--blade'];
        yield 'every matching line applies' => ['', "src/Blade/A.php\nstubs/13.8.0/View/V.phpstub\n", 'alpha,beta,gamma', 'default + blade + gamma', '--blade'];
        yield 'no match keeps default' => ['', "src/Plugin.php\n", 'alpha', 'default', ''];
        yield 'explicit default opts out' => ['default', "src/Blade/A.php\n", 'alpha', 'default', ''];
        yield 'explicit app opts out' => ['gamma', "src/Blade/A.php\n", 'alpha,gamma', 'default + gamma', ''];
        yield 'the flag of the comment comes last' => ['--no-blade', "src/Blade/A.php\n", 'alpha,beta', 'default + blade', '--blade --no-blade'];
        yield 'a flag is not repeated' => ['--blade', "src/Blade/A.php\n", 'alpha,beta', 'default + blade', '--blade'];
    }

    #[Test]
    public function a_path_with_an_undeclared_token_fails_the_registry(): void
    {
        [$exitCode] = $this->execute(self::REGISTRY + ['paths' => ['src/*' => 'blade typo']], '');

        $this->assertSame(2, $exitCode);
    }

    /** @param array<string, mixed> $registry */
    #[Test]
    #[DataProvider('rejections')]
    public function a_flag_outside_the_registry_starts_no_run(array $registry, string $selector, string $reply): void
    {
        $selection = $this->select($registry, $selector);

        $this->assertSame('error', $selection['status']);
        $this->assertSame('', $selection['flags']);
        $this->assertSame('', $selection['apps_csv']);
        $this->assertStringContainsString($reply, (string) $selection['reply']);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function rejections(): iterable
    {
        yield 'typo gets a hint' => [self::REGISTRY, 'blade --blad', '`--blad` Did you mean `--blade`?'];
        yield 'undeclared psalm flag' => [self::REGISTRY, '--set-baseline=x', '- `--set-baseline=x`'];
        yield 'unsafe flag not echoed' => [self::REGISTRY, '--$(id)', '(not echoed)'];
        yield 'help never mixes with flags' => [self::REGISTRY, 'help --blade', '`help` works only on its own'];
        yield 'registry declares no flags' => [
            \array_diff_key(self::REGISTRY, ['flags' => true]),
            '--blade',
            'Flags: none declared, or any `--plugin-option=KEY=VALUE`.',
        ];
        yield 'plugin option with a second equals' => [self::REGISTRY, '--plugin-option=a=b=c', '- `--plugin-option=a=b=c`'];
        yield 'plugin option with shell characters' => [self::REGISTRY, '--plugin-option=blade=$(id)', '(not echoed)'];
    }

    #[Test]
    public function a_malformed_declared_flag_fails_the_registry(): void
    {
        $registry = self::REGISTRY;
        $registry['flags'] = ['--blade; id' => 'injected'];

        [$exitCode, $stdout, $stderr] = $this->execute($registry, 'blade');

        $this->assertSame(2, $exitCode, $stdout);
        $this->assertStringContainsString('invalid flag', $stderr);
    }

    #[Test]
    public function an_abbreviated_ref_fails_the_registry(): void
    {
        $registry = self::REGISTRY;
        $registry['apps'][1]['ref'] = '0123456';

        [$exitCode, $stdout, $stderr] = $this->execute($registry, 'blade');

        $this->assertSame(2, $exitCode, $stdout);
        $this->assertStringContainsString('app beta ref must be a full 40-character commit SHA', $stderr);
    }

    #[Test]
    public function large_apps_start_first_while_the_report_keeps_the_selection_order(): void
    {
        $registry = [
            'groups' => ['default' => 'Baseline', 'large' => 'Slow'],
            'apps' => [
                ['name' => 'alpha', 'ref' => self::SHA, 'groups' => ['default']],
                ['name' => 'beta', 'ref' => self::SHA, 'groups' => ['default', 'large']],
                ['name' => 'gamma', 'ref' => self::SHA, 'groups' => ['default']],
            ],
        ];

        $selection = $this->select($registry, '');

        $this->assertSame('alpha,beta,gamma', $selection['apps_csv']);
        $this->assertIsArray($selection['matrix']);
        $this->assertSame(['beta', 'alpha', 'gamma'], \array_column((array) $selection['matrix']['include'], 'name'));
    }

    /**
     * @param array<string, mixed> $registry
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    private function select(array $registry, string $selector, array $env = []): array
    {
        [$exitCode, $stdout, $stderr] = $this->execute($registry, $selector, $env);
        $this->assertSame(0, $exitCode, $stderr);

        $selection = \json_decode($stdout, true, 512, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($selection);

        /** @var array<string, mixed> $selection */
        return $selection;
    }

    /**
     * @param array<string, mixed> $registry
     * @param array<string, string> $env
     * @return array{int, string, string}
     */
    private function execute(array $registry, string $selector, array $env = []): array
    {
        $process = \proc_open(
            [\PHP_BINARY, \dirname(__DIR__, 3) . '/bin/ci/delta-select-apps.php', $selector],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env + \getenv(),
        );
        $this->assertIsResource($process);

        \fwrite($pipes[0], \json_encode($registry, \JSON_THROW_ON_ERROR));
        \fclose($pipes[0]);
        $stdout = (string) \stream_get_contents($pipes[1]);
        $stderr = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        return [\proc_close($process), $stdout, $stderr];
    }
}
