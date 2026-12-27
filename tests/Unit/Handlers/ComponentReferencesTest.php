<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\References\IndirectMethodReferenceHandler;
use Symfony\Component\Process\Process;
use Tests\Psalm\LaravelPlugin\Unit\Concerns\CopiesFixtureDirectories;

/**
 * The dead-code report on Blade class components, which needs a whole project with templates. The complete report is
 * compared: a lost edge adds a finding, a wrong one hides it.
 */
#[CoversClass(IndirectMethodReferenceHandler::class)]
#[Group('subprocess')]
final class ComponentReferencesTest extends TestCase
{
    use CopiesFixtureDirectories;

    private const FIXTURE = __DIR__ . '/Fixtures/ComponentReferences';

    /** Not public, so no view gets them. */
    private const HIDDEN = [
        'PossiblyUnusedMethod DynamicInclude::hidden',
        'PossiblyUnusedMethod DynamicName::hidden',
    ];

    /** What the views do not read. */
    private const UNREAD = [
        'PossiblyUnusedMethod Alert::neverCalled',
        'PossiblyUnusedProperty Alert::$neverRead',
        // Read through Panel, which inherits the members.
        'PossiblyUnusedMethod BasePanel::inheritedUnreadMethod',
        'PossiblyUnusedProperty BasePanel::$inheritedUnread',
        'PossiblyUnusedMethod Panel::iconUnreadMethod',
    ];

    /** What `Component::data()` keeps from every view. */
    private const WITHHELD = [
        'PossiblyUnusedProperty Panel::$excepted',
        'PossiblyUnusedProperty Panel::$static',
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
    public function it_reports_only_what_the_view_of_a_component_does_not_read(): void
    {
        $this->assertReport([...self::HIDDEN, ...self::UNREAD, ...self::WITHHELD], $this->runPsalm());

        // Only the template changes, so the edges of the unchanged class must follow it.
        $template = $this->copy . '/resources/views/components/alert.blade.php';
        \file_put_contents($template, \str_replace('@if ($isUrgent()) ! @endif', '{{ $neverRead }}', (string) \file_get_contents($template)));

        $unread = [...\array_diff(self::UNREAD, ['PossiblyUnusedProperty Alert::$neverRead']), 'PossiblyUnusedMethod Alert::isUrgent'];
        $this->assertReport([...self::HIDDEN, ...$unread, ...self::WITHHELD], $this->runPsalm(threads: 4));
    }

    #[Test]
    public function it_counts_all_public_members_as_read_without_blade_analysis(): void
    {
        $this->assertReport([...self::HIDDEN, ...self::WITHHELD], $this->runPsalm('psalm-without-blade.xml'));
    }

    /**
     * @param list<string> $expected
     * @param list<string> $actual
     */
    private function assertReport(array $expected, array $actual): void
    {
        \sort($expected);
        \sort($actual);

        $this->assertSame($expected, $actual);
    }

    /**
     * @return list<string> the `*Unused*` findings: type and symbol, `App\View\Components\` left out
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
