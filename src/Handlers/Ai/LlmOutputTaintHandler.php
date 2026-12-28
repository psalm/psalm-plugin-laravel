<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Ai;

use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use Psalm\Plugin\EventHandler\AddTaintsInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Type\Atomic\TNamedObject;

/**
 * Sources reads of the Laravel AI response properties that hold model output as
 * `input` taint. The output is downstream of everything that reached the prompt
 * (indirect prompt injection), so unsanitized flow into SQL, shell, HTML, header
 * or filesystem sinks should report the matching `Tainted*` issue.
 *
 * Psalm reads `@psalm-taint-source` on a declared property too, but one map here
 * covers each property and the subclasses that inherit it. Psalm asks
 * {@see AddTaintsInterface} on every property read, so a
 * repeated or scoped read of the same property is sourced too (vimeo/psalm#17460);
 * the response stubs annotate the method returns declaratively, and
 * their `offsetGet()` annotation also sources `$response['field']`.
 *
 * @see https://genai.owasp.org/llmrisk/llm01-prompt-injection/ OWASP LLM01:2025
 * @see https://github.com/laravel/ai Laravel AI SDK
 *
 * @psalm-api
 *
 * @internal
 */
final class LlmOutputTaintHandler implements AddTaintsInterface
{
    /**
     * Property => classes declaring it with model-generated contents. Keyed per
     * property, not as classes x properties: each belongs to a different response
     * hierarchy, and a cross-product would source same-named properties on
     * unrelated classes. Subclasses (`AgentResponse`, `StructuredStep`, user
     * wrappers) match via `classExtendsOrImplements`, so only roots are listed.
     *
     * @var array<string, list<string>>
     */
    private const TAINTED_PROPERTIES = [
        'text' => [
            'Laravel\\Ai\\Responses\\TextResponse',
            'Laravel\\Ai\\Responses\\StreamableAgentResponse',
            // A transcript of user-supplied audio is attacker-authored text.
            'Laravel\\Ai\\Responses\\TranscriptionResponse',
            'Laravel\\Ai\\Responses\\Data\\Step',
            'Laravel\\Ai\\Gateway\\StepResponse',
            'Laravel\\Ai\\Responses\\Data\\TranscriptionSegment',
        ],
        // A plain `array`, so offset reads propagate.
        'structured' => [
            'Laravel\\Ai\\Responses\\StructuredAgentResponse',
            'Laravel\\Ai\\Responses\\StructuredTextResponse',
            'Laravel\\Ai\\Responses\\Data\\StructuredStep',
            'Laravel\\Ai\\Gateway\\StepResponse',
        ],
        'reasoning' => [
            'Laravel\\Ai\\Responses\\TextResponse',
            'Laravel\\Ai\\Responses\\StreamableAgentResponse',
            'Laravel\\Ai\\Responses\\Data\\Step',
            'Laravel\\Ai\\Gateway\\StepResponse',
        ],
        // No type test pins a flow: payloads leave only through `Collection` reads,
        // where Psalm drops the edge. Stays registered for when it doesn't.
        'citations' => [
            'Laravel\\Ai\\Responses\\StreamableAgentResponse',
        ],
        'delta' => [
            'Laravel\\Ai\\Streaming\\Events\\TextDelta',
            'Laravel\\Ai\\Streaming\\Events\\ReasoningDelta',
        ],
        // Classification answers come verbatim from the provider and are never
        // validated against the options the caller offered.
        'choice' => [
            'Laravel\\Ai\\Responses\\Data\\ChoiceAnswer',
        ],
        'legend' => [
            'Laravel\\Ai\\Responses\\Data\\ScoreAnswer',
        ],
        'answers' => [
            'Laravel\\Ai\\Responses\\ClassificationResponse',
        ],
    ];

    /**
     * The input taints of a read of a model-output property on a laravel/ai
     * response (or a subclass of one), 0 for any other expression.
     */
    #[\Override]
    public static function addTaints(AddRemoveTaintsEvent $event): int
    {
        $expr = $event->getExpr();

        if (!$expr instanceof PropertyFetch || !$expr->name instanceof Identifier) {
            return 0;
        }

        $taintedClasses = self::TAINTED_PROPERTIES[$expr->name->name] ?? null;

        if ($taintedClasses === null) {
            return 0;
        }

        $codebase = $event->getCodebase();
        $varType = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->var);

        if (!$varType instanceof \Psalm\Type\Union) {
            return 0;
        }

        foreach ($varType->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject) {
                continue;
            }

            if (\in_array($atomic->value, $taintedClasses, true)) {
                return $codebase->getInputTaints();
            }

            // Subclasses, including a project's own response wrapper.
            if ($codebase->classExists($atomic->value)) {
                foreach ($taintedClasses as $taintedClass) {
                    if ($codebase->classExtendsOrImplements($atomic->value, $taintedClass)) {
                        return $codebase->getInputTaints();
                    }
                }
            }
        }

        return 0;
    }
}
