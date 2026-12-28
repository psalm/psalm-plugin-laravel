<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\AdHocMessages;

final class SupportAgent
{
    use \Laravel\Ai\Promptable;
}

function promptWithAttackerControlledHistory(\Illuminate\Http\Request $request): \Laravel\Ai\Responses\AgentResponse
{
    $history = [[
        'role' => 'user',
        'content' => (string) $request->input('history'),
    ]];

    return (new SupportAgent())
        ->withMessages($history) // error: TaintedLlmPrompt "Detected tainted LLM prompt"
        ->prompt('Summarize the support case.');
}
?>
