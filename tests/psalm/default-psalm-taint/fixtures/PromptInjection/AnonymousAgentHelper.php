<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function configurableSystemAgent(\Illuminate\Http\Request $request): \Laravel\Ai\Contracts\Agent {
    // The agent() helper is the friendliest way to spin up an inline agent;
    // it also makes the system prompt trivial to attacker-control if a
    // request value reaches the first argument.
    return \Laravel\Ai\agent((string) $request->input('sys')); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}
?>
