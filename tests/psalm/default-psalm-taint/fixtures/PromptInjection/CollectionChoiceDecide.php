<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
// psalm-tester: requires class Laravel\Ai\Classification\CollectionChoice
declare(strict_types=1);

namespace App\CollectionChoiceDecide;

// `CollectionChoice::decide()` builds Classification::of($text) and new Choice($question, ...)
// inside vendor code, which Psalm never analyses, so the sinks sit on decide() itself.
function attackerControlledQuestion(\Illuminate\Http\Request $request, \Laravel\Ai\Classification\CollectionChoice $choice): mixed
{
    return $choice->decide((string) $request->input('question'), 'The customer asked about their invoice.'); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}

function attackerControlledText(\Illuminate\Http\Request $request, \Laravel\Ai\Classification\CollectionChoice $choice): mixed
{
    return $choice->decide('Which team?', (string) $request->input('text')); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}

function cleanDecision(\Laravel\Ai\Classification\CollectionChoice $choice): mixed
{
    return $choice->decide('Which team?', 'The customer asked about their invoice.');
}
?>
