--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelAiCapability::skipUnlessInstalled();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\SubAgents;

final class ResearchSubAgent
{
    use \Laravel\Ai\Promptable;
}

/**
 * Mirrors `Laravel\Ai\Tools\AgentTool::handle()`: a parent agent exposes another
 * agent as a tool, and the task text the parent model chose is forwarded verbatim
 * into the sub-agent's prompt. `$request['task']` resolves to the sourced
 * `Tools\Request::offsetGet()` and `Promptable::prompt()` is an `llm_prompt` sink.
 */
final class ResearchDelegationTool implements \Laravel\Ai\Contracts\Tool
{
    #[\Override]
    public function description(): \Stringable|string
    {
        return 'Delegates a task to the research sub-agent.';
    }

    #[\Override]
    public function handle(\Laravel\Ai\Tools\Request $request): string
    {
        return (new ResearchSubAgent())->prompt((string) $request['task'])->text;
    }

    #[\Override]
    public function schema(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return ['task' => $schema->string()->required()];
    }
}
?>
--EXPECTF--
TaintedLlmPrompt on line %d: Detected tainted LLM prompt
