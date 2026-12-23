<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\ClassificationDecide;

// KNOWN LIMITATION: AiServiceProvider registers this as a Str macro, so Psalm sees only a
// Macroable pseudo-method. There is no per-method docblock where the llm_prompt sink can live.
// Caveat docblock: Laravel\Ai\Classification.
function decideAttackerControlledState(\Illuminate\Http\Request $request): void
{
    $state = (string) $request->input('state');

    \Illuminate\Support\Str::decide($state, 'Is this state safe?');
    \Illuminate\Support\Str::of($state)->decide('Is this state safe?');
}
?>
