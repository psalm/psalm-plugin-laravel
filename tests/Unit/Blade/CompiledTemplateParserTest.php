<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Blade;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Blade\CompiledTemplateParser;
use Psalm\LaravelPlugin\Blade\ContractParser;
use Psalm\LaravelPlugin\Blade\ShadowCompiler;
use Psalm\LaravelPlugin\Blade\ShadowResult;
use Psalm\LaravelPlugin\Blade\ViewReferenceCollector;

#[CoversClass(CompiledTemplateParser::class)]
final class CompiledTemplateParserTest extends TestCase
{
    #[Test]
    public function the_same_source_is_parsed_once(): void
    {
        $parser = new CompiledTemplateParser();

        $statements = $parser->recoverable('<?php echo $a;');

        $this->assertCount(1, $statements);
        $this->assertSame($statements, $parser->strict('<?php echo $a;'));
        $this->assertNotSame($statements, $parser->strict('<?php echo $b;'));
    }

    #[Test]
    public function a_syntax_error_leaves_the_other_statements_to_the_recoverable_parse_only(): void
    {
        $parser = new CompiledTemplateParser();
        $broken = '<?php echo $a; $b = ; echo $c;';

        $this->assertNotSame([], $parser->recoverable($broken));
        $this->assertNull($parser->strict($broken));
        $this->assertNotNull($parser->strict('<?php echo $a;'), 'an error must not stick to the next template');
        $this->assertNull($parser->strict($broken));
    }

    #[Test]
    public function an_unrecoverable_source_has_no_statements(): void
    {
        $parser = new CompiledTemplateParser();

        $this->assertSame([], $parser->recoverable('<?php if ($a) { echo $b;'));
        $this->assertNull($parser->strict('<?php if ($a) { echo $b;'));
    }

    /** The prelude and the suppression comments of a shadow add nothing the contract or the includes read. */
    #[Test]
    public function the_compiled_output_and_the_whole_shadow_give_the_same_facts(): void
    {
        $source = <<<'BLADE'
            @php /** @var \App\Post $post */ @endphp
            {{-- @psalm-suppress UndefinedPropertyFetch --}}
            <h1>{{ $post->title }}</h1>
            @foreach ($tags as $tag) {{ $tag }} @endforeach
            @include('partials.footer')
            BLADE;
        $compiler = new ShadowCompiler(new BladeCompiler(new Filesystem(), \sys_get_temp_dir()));

        $shadow = $compiler->compile('/views/page.blade.php', $source);

        $this->assertInstanceOf(ShadowResult::class, $shadow);
        $this->assertStringContainsString('/** @psalm-suppress UndefinedPropertyFetch */', $shadow->contents);
        $this->assertStringNotContainsString('@psalm-suppress', $shadow->compiled);
        $this->assertEquals(
            (new ContractParser())->parseDataContract($source, $shadow->contents),
            (new ContractParser())->parseDataContract($source, $shadow->compiled),
        );
        $this->assertSame([['partials.footer'], false], (new ViewReferenceCollector())->collectDataIncludes($shadow->compiled));
        $this->assertSame([['partials.footer'], false], (new ViewReferenceCollector())->collectDataIncludes($shadow->contents));
    }
}
