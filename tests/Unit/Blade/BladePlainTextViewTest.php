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

    private const ARGUMENTS = ['--threads=2', '--no-progress', '--taint-analysis', '--output-format=json'];

    protected static function resetFixtureAnalyses(): void
    {
        (new Filesystem())->deleteDirectory(self::FIXTURE . '/.cache');
    }

    #[Test]
    public function only_html_and_quote_taint_at_selected_template_output_is_exempt(): void
    {
        self::resetFixtureAnalyses();
        $report = self::FIXTURE . '/.cache/cold.json';
        $warm = $this->decodeIssues($this->analyzeFixtureSequence(
            self::FIXTURE,
            [[...self::ARGUMENTS, '--report=' . $report], self::ARGUMENTS],
        ));
        $this->assertFileExists($report);
        $cold = \json_decode((string) \file_get_contents($report), true, flags: \JSON_THROW_ON_ERROR);
        $this->assertIsArray($cold);
        $findings = [];

        foreach ($cold as $issue) {
            $this->assertIsArray($issue);
            $type = (string) $issue['type'];

            if (\str_starts_with($type, 'Tainted')) {
                $findings[] = \sprintf('%s:%d %s', $issue['file_name'], $issue['line_from'], $type);
            }
        }

        \sort($findings);

        $this->assertSame([
            'resources/views/direct.blade.php:10 TaintedFile',
            'resources/views/direct.blade.php:10 TaintedSSRF',
            'resources/views/direct.blade.php:11 TaintedHtml',
            'resources/views/direct.blade.php:13 TaintedUserSecret',
            'resources/views/direct.blade.php:14 TaintedHtml',
            'resources/views/direct.blade.php:14 TaintedTextWithQuotes',
            'resources/views/direct.blade.php:15 TaintedHtml',
            'resources/views/direct.blade.php:15 TaintedTextWithQuotes',
            'resources/views/direct.blade.php:16 TaintedHtml',
            'resources/views/direct.blade.php:16 TaintedTextWithQuotes',
            'resources/views/emails/digest-html.blade.php:1 TaintedHtml',
            'resources/views/emails/digest-html.blade.php:1 TaintedTextWithQuotes',
            'resources/views/html-partial.blade.php:1 TaintedHtml',
            'resources/views/html-partial.blade.php:1 TaintedTextWithQuotes',
            'resources/views/html-partial.blade.php:2 TaintedHtml',
            'resources/views/html-partial.blade.php:2 TaintedTextWithQuotes',
        ], $findings);

        \sort($cold);
        \sort($warm);

        $this->assertSame($cold, $warm);
    }
}
