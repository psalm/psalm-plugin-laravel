<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\References\ComponentReferenceHandler;
use Symfony\Component\Process\Process;
use Tests\Psalm\LaravelPlugin\Unit\Concerns\CopiesFixtureDirectories;

/**
 * Whole-project coverage of the dead-code report on Blade class components: Psalm reports dead code only for a whole
 * project, so every case is a file of one fixture app. The complete report is compared, because a lost edge adds a
 * finding and an edge from the wrong source hides one.
 */
#[CoversClass(ComponentReferenceHandler::class)]
#[Group('subprocess')]
final class ComponentReferencesTest extends TestCase
{
    use CopiesFixtureDirectories;

    private const FIXTURE = __DIR__ . '/Fixtures/ComponentReferences';

    /** The expected findings, `App\View\Components\` left out. */
    private const REPORT = [
        // The template reads the other members, and the constructor calls buildTitle().
        'PossiblyUnusedMethod Alert::neverCalled',
        'PossiblyUnusedProperty Alert::$neverRead',
        'PossiblyUnusedProperty Badge::$readByCompactView',
        // Read through Panel, which inherits the members and the constructor with its autowired PanelTheme.
        'PossiblyUnusedMethod BasePanel::inheritedUnreadMethod',
        'PossiblyUnusedProperty BasePanel::$inheritedUnread',
        // A trait method. Psalm reports no property of a trait.
        'PossiblyUnusedMethod Panel::iconUnreadMethod',
        'PossiblyUnusedProperty Panel::$excepted',
        'PossiblyUnusedProperty Panel::$static',
        // Every public member counts as read when the view or its read set is not known, a protected one does not.
        'PossiblyUnusedMethod DynamicInclude::hidden',
        'PossiblyUnusedMethod DynamicName::hidden',
        'PossiblyUnusedMethod InlineBlade::hidden',
        'PossiblyUnusedMethod Uncompilable::hidden',
        // The view is known and reads nothing. OverriddenData has the same view, but its own data() may pass any member.
        'PossiblyUnusedMethod EmptyView::exposedMethod',
        'PossiblyUnusedMethod EmptyView::hidden',
        'PossiblyUnusedProperty EmptyView::$exposed',
        // Named only by PHP code, in another file and in the same one.
        'PossiblyUnusedMethod PhpOnly::exposedMethod',
        'PossiblyUnusedMethod PhpOnly::hidden',
        'PossiblyUnusedProperty App\SameFileComponent::$unread',
        // Used only by the constructor of a component that dead code names, or nothing.
        'PossiblyUnusedMethod App\Registry::deadMethod',
        'UnusedClass UsedByOnlyFromDeadCode',
        'UnusedClass UsedByUnreferenced',
    ];

    private string $copy;

    /** Under the repository, or Psalm warns on stderr that it is not in a git repository. */
    #[\Override]
    protected function setUp(): void
    {
        $this->copy = self::FIXTURE . '/.copy-' . (int) \getmypid();
        $this->copyDirectory(self::FIXTURE, $this->copy);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->copy);
    }

    #[Test]
    public function it_reports_only_what_the_view_of_a_used_component_does_not_read(): void
    {
        $this->assertReport(self::REPORT, $this->runPsalm());

        // Each edit is in a component of its own. Only the template of Alert changes, only the class of the others.
        $this->edit('resources/views/components/alert.blade.php', '@if ($isUrgent()) ! @endif', '{{ $neverRead }}');
        $this->edit('app/View/Components/Badge.php', 'components.badge', 'components.badge-compact');
        $this->edit('app/View/Components/EmptyView.php', 'public string $exposed', "public string \$added = '';\n\n    public string \$exposed");
        $this->edit('app/View/Components/PhpOnly.php', 'function exposedMethod', "function readLater(): int\n    {\n        return 1;\n    }\n\n    public function exposedMethod");

        $edited = [
            ...\array_diff(self::REPORT, ['PossiblyUnusedProperty Alert::$neverRead', 'PossiblyUnusedProperty Badge::$readByCompactView']),
            'PossiblyUnusedMethod Alert::isUrgent',
            'PossiblyUnusedMethod Badge::label',
            'PossiblyUnusedProperty EmptyView::$added',
        ];
        $this->assertReport($edited, $this->runPsalm(), 'warm');

        // Psalm forks only when there are more files than threads.
        $this->removeDirectory($this->copy . '/.cache');
        $this->assertReport($edited, $this->runPsalm(threads: 4), 'cold, 4 threads');
    }

    #[Test]
    public function it_counts_all_public_members_as_read_without_blade_analysis(): void
    {
        $findings = $this->runPsalm('psalm-without-blade.xml');

        $this->assertReport(
            ['PossiblyUnusedMethod PhpOnly::hidden'],
            \array_filter($findings, static fn(string $finding): bool => \str_contains($finding, 'PhpOnly') || \str_contains($finding, 'SameFile')),
        );
        $this->assertContains('UnusedClass UsedByUnreferenced', $findings);
        $this->assertContains('UnusedClass UsedByOnlyFromDeadCode', $findings);
    }

    /**
     * @param array<string> $expected
     * @param array<string> $actual
     */
    private function assertReport(array $expected, array $actual, string $run = ''): void
    {
        \sort($expected);
        \sort($actual);

        $this->assertSame($expected, $actual, $run);
    }

    private function edit(string $file, string $search, string $replace): void
    {
        $path = $this->copy . '/' . $file;
        $source = (string) \file_get_contents($path);
        $this->assertStringContainsString($search, $source);
        \file_put_contents($path, \str_replace($search, $replace, $source));
    }

    /**
     * @return list<string> the `*Unused*` findings: type and symbol
     */
    private function runPsalm(string $config = 'psalm.xml', int $threads = 1): array
    {
        $process = new Process(
            [\PHP_BINARY, \dirname(__DIR__, 3) . '/vendor/bin/psalm', '-c', $config, '--threads=' . $threads, '--no-progress', '--output-format=json'],
            $this->copy,
        );
        $process->setTimeout(300);
        $process->run();

        $this->assertSame('', \trim($process->getErrorOutput()));
        $this->assertSame(2, $process->getExitCode(), $process->getOutput());

        $findings = [];
        /** @var array{type: string, message: string, snippet: string} $issue */
        foreach ((array) \json_decode($process->getOutput(), true, flags: \JSON_THROW_ON_ERROR) as $issue) {
            if (\str_contains($issue['type'], 'Unused')) {
                // The message of an unused return value names no symbol.
                $symbol = \preg_match('/App\\\\\S+/', $issue['message'], $matches) === 1 ? $matches[0] : $issue['snippet'];
                $findings[] = $issue['type'] . ' ' . \str_replace('App\View\Components\\', '', $symbol);
            }
        }

        return $findings;
    }
}
