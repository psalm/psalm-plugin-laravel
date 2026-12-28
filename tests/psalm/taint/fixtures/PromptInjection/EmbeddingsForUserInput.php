<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function indexUserText(\Illuminate\Http\Request $request): \Laravel\Ai\PendingResponses\PendingEmbeddingsGeneration {
    // Query embeddings are sent to a vector-search provider, not a generative
    // model. This ordinary search path must remain clean; Embeddings::for()
    // is intentionally not an llm_prompt sink.
    return \Laravel\Ai\Embeddings::for([(string) $request->input('note')]);
}
?>
