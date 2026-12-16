<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Blade;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Blade\ContractParser;
use Psalm\LaravelPlugin\Blade\ParsedTemplate;
use Psalm\LaravelPlugin\Blade\ShadowCompiler;
use Psalm\LaravelPlugin\Blade\ViewReferenceCollector;

#[CoversClass(ParsedTemplate::class)]
final class ParsedTemplateTest extends TestCase
{
    #[Test]
    public function a_syntax_error_keeps_the_recovered_statements_but_fails_the_strict_read(): void
    {
        $parsed = ParsedTemplate::parse('<?php echo $a; $b = ; echo $c;');

        $this->assertNotSame([], $parsed->statements);
        $this->assertNull($parsed->strict());
    }

    #[Test]
    public function an_unrecoverable_source_has_no_statements(): void
    {
        $parsed = ParsedTemplate::parse('<?php if ($a) { echo $b;');

        $this->assertSame([], $parsed->statements);
        $this->assertNull($parsed->strict());
    }

    /**
     * The readers walk Blade's output, not the shadow: the prelude and the suppression comments must
     * stay statement-free, or a fact they add is missed.
     */
    #[Test]
    public function the_shadow_adds_no_fact_to_blades_output(): void
    {
        $source = <<<'BLADE'
            @php /** @var \App\Post $post */ @endphp
            {{-- @psalm-suppress UndefinedPropertyFetch --}}
            <h1>{{ $post->title }}</h1>
            @foreach ($tags as $tag) {{ $tag }} @endforeach
            @include('partials.footer')
            BLADE;
        $compiler = new ShadowCompiler(new BladeCompiler(new Filesystem(), \sys_get_temp_dir()));
        $blade = $compiler->compileBlade('/views/page.blade.php', $source);
        $this->assertIsString($blade);
        $compiled = ParsedTemplate::parse($blade);
        $shadow = ParsedTemplate::parse($compiler->shadow($source, $compiled)->contents);

        $this->assertStringContainsString('@psalm-suppress UndefinedPropertyFetch', $shadow->php);
        $contract = (new ContractParser())->parseDataContract($source, $compiled);
        $this->assertSame(['post', 'tag', 'tags'], $contract->readVariables);
        $this->assertEquals((new ContractParser())->parseDataContract($source, $shadow), $contract);

        $includes = (new ViewReferenceCollector())->collectDataIncludes($compiled);
        $this->assertSame([['partials.footer'], false], $includes);
        $this->assertSame($includes, (new ViewReferenceCollector())->collectDataIncludes($shadow));
    }
}
