<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Stubs;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The gated mail-address sink stubs re-declare methods that also exist, sink-free, in stubs/common
 * (#2382). Psalm merges the two, so any drift in a signature or docblock would silently change what
 * the plugin reports only on stacks that lack both CRLF guards, which no CI cell runs.
 */
#[CoversNothing]
final class MailAddressSinkStubParityTest extends TestCase
{
    private const GATED_DIRECTORY = 'stubs/gated/mail-address-sinks';

    /** @return iterable<string, array{string, int}> relative stub path => expected number of sunk methods */
    public static function stubs(): iterable
    {
        yield 'Mailable' => ['Mail/Mailable.phpstub', 5];
        yield 'MailMessage' => ['Notifications/Messages/MailMessage.phpstub', 4];
    }

    #[Test]
    #[DataProvider('stubs')]
    public function gated_stub_equals_common_except_for_the_sink_lines(string $relativePath, int $expectedSunkMethods): void
    {
        $gated = $this->parseClass(self::GATED_DIRECTORY . '/' . $relativePath);
        $common = $this->parseClass('stubs/common/' . $relativePath);

        // The class header is repeated in the gated stub so that re-declaring the class does not wipe its parents.
        $this->assertSame($this->classHeader($common), $this->classHeader($gated));

        $gatedMethods = $this->methodsByName($gated);
        $commonMethods = $this->methodsByName($common);
        $printer = new Standard();

        $this->assertCount($expectedSunkMethods, $gatedMethods);

        foreach ($gatedMethods as $name => $gatedMethod) {
            $this->assertArrayHasKey($name, $commonMethods, "{$name}() is gated but not declared in common.");
            $commonMethod = $commonMethods[$name];

            $this->assertSame(
                $printer->prettyPrint([$this->withoutComments($commonMethod)]),
                $printer->prettyPrint([$this->withoutComments($gatedMethod)]),
                "{$name}() signature drifted between common and gated.",
            );

            $gatedDocblock = $this->docblock($gatedMethod);
            $commonDocblock = $this->docblock($commonMethod);

            $this->assertStringContainsString('@psalm-taint-sink header $address', $gatedDocblock);
            $this->assertStringNotContainsString('@psalm-taint-sink', $commonDocblock);
            $this->assertSame(
                $this->normalizedWithoutSinks($commonDocblock),
                $this->normalizedWithoutSinks($gatedDocblock),
                "{$name}() docblock drifted between common and gated.",
            );
        }
    }

    /** The gated stubs load after the version dirs, so a version override of these classes would be silently undone. */
    #[Test]
    public function no_version_directory_declares_the_gated_classes(): void
    {
        $versionStubs = [];
        foreach (\glob(\dirname(__DIR__, 3) . '/stubs/[0-9]*', \GLOB_ONLYDIR) ?: [] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'phpstub') {
                    $versionStubs[] = $file->getPathname();
                }
            }
        }

        // An empty scan would make the check below vacuous.
        $this->assertNotEmpty($versionStubs);

        $declaring = \array_filter(
            $versionStubs,
            static fn(string $path): bool => \preg_match('/^\s*(?:final\s+)?class\s+(?:Mailable|MailMessage)\b/m', (string) \file_get_contents($path)) === 1,
        );

        $this->assertSame([], \array_values($declaring));
    }

    private function parseClass(string $relativePath): Node\Stmt\Class_
    {
        $path = \dirname(__DIR__, 3) . '/' . $relativePath;
        $source = \file_get_contents($path);
        $this->assertIsString($source, "Unable to read {$path}.");

        $statements = (new ParserFactory())->createForNewestSupportedVersion()->parse($source);
        $this->assertIsArray($statements);

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());

        $class = (new NodeFinder())->findFirstInstanceOf($traverser->traverse($statements), Node\Stmt\Class_::class);
        $this->assertInstanceOf(Node\Stmt\Class_::class, $class);

        return $class;
    }

    private function classHeader(Node\Stmt\Class_ $class): string
    {
        return \implode(' ', [
            $class->namespacedName?->toString() ?? '',
            'extends ' . ($class->extends?->toString() ?? ''),
            'implements ' . \implode(',', \array_map(static fn(Node\Name $name): string => $name->toString(), $class->implements)),
        ]);
    }

    /** @return array<string, Node\Stmt\ClassMethod> */
    private function methodsByName(Node\Stmt\Class_ $class): array
    {
        $methods = [];
        foreach ($class->getMethods() as $method) {
            $methods[$method->name->toString()] = $method;
        }

        return $methods;
    }

    private function withoutComments(Node\Stmt\ClassMethod $method): Node\Stmt\ClassMethod
    {
        $copy = clone $method;
        $copy->setAttribute('comments', []);

        return $copy;
    }

    private function docblock(Node\Stmt\ClassMethod $method): string
    {
        return $method->getDocComment()?->getText() ?? '';
    }

    /** Drops the sink lines and the blank ` *` separator that only exists to set them off. */
    private function normalizedWithoutSinks(string $docblock): string
    {
        $withoutSinks = \preg_replace('/^[ \t]*\*[ \t]*@psalm-taint-sink[^\n]*\n/m', '', $docblock);
        $this->assertIsString($withoutSinks);

        $trimmed = \preg_replace('/\n[ \t]*\*[ \t]*\n(?=[ \t]*\*\/)/', "\n", $withoutSinks);
        $this->assertIsString($trimmed);

        return $trimmed;
    }
}
