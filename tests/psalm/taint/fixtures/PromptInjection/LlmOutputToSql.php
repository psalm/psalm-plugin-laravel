<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function executeLlmCommand(\Laravel\Ai\Responses\AgentResponse $response): void {
    // Classic LLM-output-to-SQL: model picks a column/condition based on user intent,
    // app interpolates the raw text into a raw query.
    \Illuminate\Support\Facades\DB::select($response->text); // error: TaintedSql "Detected tainted SQL"
}
?>
