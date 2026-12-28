<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\Agents;

final class SupportAgent
{
    use \Laravel\Ai\Promptable;
}

function askSupport(\Illuminate\Http\Request $request): \Laravel\Ai\Responses\AgentResponse {
    $question = (string) $request->input('q');

    return (new SupportAgent())->prompt($question); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}
?>
