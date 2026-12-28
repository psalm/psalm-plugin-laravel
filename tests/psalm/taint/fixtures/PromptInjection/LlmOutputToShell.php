<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function runLlmSuggestedCommand(\Laravel\Ai\Responses\AgentResponse $response): void {
    // Agentic-coding pattern: the model returns a shell line, the wrapper runs it.
    $process = new \Illuminate\Process\PendingProcess(); // error: TooFewArguments "Too few arguments for Illuminate\Process\PendingProcess::__construct - expecting factory to be passed"
    $process->run($response->text); // error: TaintedShell "Detected tainted shell code"
}
?>
