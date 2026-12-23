<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Ai;

use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\LaravelPlugin\Handlers\Ai\LlmOutputTaintHandler;
use Psalm\NodeTypeProvider;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Early-exit gates of {@see LlmOutputTaintHandler}. Which classes resolve
 * to a source, and the taint flow itself, need a real Psalm analyzer and are
 * covered by the type tests in `tests/psalm/default-psalm-taint/fixtures/PromptInjection/`.
 */
#[CoversClass(LlmOutputTaintHandler::class)]
final class LlmOutputTaintHandlerTest extends TestCase
{
    #[Test]
    public function it_adds_no_taints_for_properties_that_do_not_hold_model_output(): void
    {
        $codebase = $this->createCodebase();
        $event = $this->createEvent(
            expr: $this->propertyFetch('usage'),
            codebase: $codebase,
            varType: $this->namedObjectType('Laravel\\Ai\\Responses\\AgentResponse'),
        );

        $this->assertSame(0, LlmOutputTaintHandler::addTaints($event));
    }

    #[Test]
    public function it_adds_no_taints_when_the_receiver_type_is_unknown_or_not_an_object(): void
    {
        $codebase = $this->createCodebase();

        foreach ([null, Type::getString()] as $varType) {
            $event = $this->createEvent(
                expr: $this->propertyFetch('text'),
                codebase: $codebase,
                varType: $varType,
            );

            $this->assertSame(0, LlmOutputTaintHandler::addTaints($event));
        }
    }

    private function propertyFetch(string $propertyName): PropertyFetch
    {
        return new PropertyFetch(new Variable('response'), new Identifier($propertyName));
    }

    private function namedObjectType(string $fqcn): Union
    {
        return new Union([new Type\Atomic\TNamedObject($fqcn)]);
    }

    private function createCodebase(): Codebase
    {
        return (new \ReflectionClass(Codebase::class))->newInstanceWithoutConstructor();
    }

    private function createEvent(
        \PhpParser\Node\Expr $expr,
        Codebase $codebase,
        ?Union $varType,
    ): AddRemoveTaintsEvent {
        $nodeTypeProvider = $this->createStub(NodeTypeProvider::class);
        $nodeTypeProvider->method('getType')->willReturn($varType);

        $source = $this->createStub(StatementsSource::class);
        $source->method('getNodeTypeProvider')->willReturn($nodeTypeProvider);
        $source->method('getFileName')->willReturn('/dev/null');
        $source->method('getFilePath')->willReturn('/dev/null');

        return new AddRemoveTaintsEvent(
            expr: $expr,
            context: new Context(),
            statements_source: $source,
            codebase: $codebase,
        );
    }
}
