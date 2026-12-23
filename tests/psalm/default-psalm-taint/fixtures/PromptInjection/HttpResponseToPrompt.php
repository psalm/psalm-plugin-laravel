<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\Agents;

final class FetchAgent
{
    use \Laravel\Ai\Promptable;
}

function summarizeRemoteDocument(\Illuminate\Http\Client\Response $response): \Laravel\Ai\Responses\AgentResponse {
    // Indirect prompt injection: the fetched body may contain hostile instructions
    // a third party planted on the target page or RAG corpus.
    return (new FetchAgent())->prompt($response->body()); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}
?>
