<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Blade;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('subprocess')]
final class BladePlainTextViewTest extends TestCase
{
    use AnalysesFixtureApp;

    private const FIXTURE = __DIR__ . '/Fixtures/BladePlainTextView';

    protected static function resetFixtureAnalyses(): void
    {
        (new Filesystem())->deleteDirectory(self::FIXTURE . '/.cache');
    }

    #[Test]
    public function only_html_and_quote_taint_at_selected_template_output_is_exempt(): void
    {
        self::resetFixtureAnalyses();
        $findings = [];

        foreach ($this->decodeIssues($this->analyzeFixture(self::FIXTURE, ['--no-progress', '--taint-analysis', '--output-format=json'])) as $issue) {
            $type = (string) $issue['type'];

            if (\str_starts_with($type, 'Tainted')) {
                $findings[] = \sprintf('%s:%d %s', (string) $issue['file_name'], (int) $issue['line_from'], $type);
            }
        }

        \sort($findings);

        // Selected: `direct:1` (in-template source) and `emails/digest-text` (view data) report nothing.
        $this->assertSame([
            'resources/views/direct.blade.php:3 TaintedFile',
            'resources/views/direct.blade.php:3 TaintedSSRF',
            'resources/views/direct.blade.php:5 TaintedUserSecret',
            'resources/views/direct.blade.php:6 TaintedHtml',
            'resources/views/direct.blade.php:6 TaintedTextWithQuotes',
            'resources/views/emails/digest-html.blade.php:1 TaintedHtml',
            'resources/views/emails/digest-html.blade.php:1 TaintedTextWithQuotes',
        ], $findings);
    }
}
