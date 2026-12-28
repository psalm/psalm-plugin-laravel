<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

use Laravel\Ai\Reranking;

function rerankUserQuery(\Illuminate\Http\Request $request): void {
    Reranking::of(['A document'])->rerank((string) $request->input('query')); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
}

function rerankConstantQuery(): void {
    Reranking::of(['A document'])->rerank('trusted query');
}
?>
