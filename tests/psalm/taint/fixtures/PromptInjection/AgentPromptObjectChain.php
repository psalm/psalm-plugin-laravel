<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function buildAttackerControlledPrompt(
    \Illuminate\Http\Request $request,
    \Laravel\Ai\Prompts\AgentPrompt $base,
): \Laravel\Ai\Prompts\AgentPrompt {
    // Direct construction of AgentPrompt bypasses the Promptable trait sinks;
    // the stub layers `@psalm-taint-sink llm_prompt $prompt` onto prepend() and
    // friends so this branch is still detected.
    return $base->prepend((string) $request->input('preamble')); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}
?>
