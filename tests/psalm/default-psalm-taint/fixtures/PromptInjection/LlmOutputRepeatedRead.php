<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function readAfterGuard(\Laravel\Ai\Responses\AgentResponse $response): void {
    // The guard reads `$response->text` first; the read inside the branch is a second
    // read of the same property in one scope, and must be sourced on its own.
    if ($response->text !== '') {
        $query = 'SELECT ' . $response->text;
        \Illuminate\Support\Facades\DB::select($query); // error: TaintedSql "Detected tainted SQL"
    }
}

function readAfterLengthCheck(\Laravel\Ai\Responses\AgentResponse $response): void {
    if (strlen($response->text) > 0) {
        \Illuminate\Support\Facades\DB::select($response->text); // error: TaintedSql "Detected tainted SQL"
    }
}
?>
