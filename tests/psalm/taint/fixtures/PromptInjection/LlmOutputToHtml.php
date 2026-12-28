<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function renderChatTurn(\Laravel\Ai\Responses\AgentResponse $response): void {
    // Most common XSS source in chat UIs: server-rendered LLM output dropped
    // directly into the response body without escaping.
    echo $response->text; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
