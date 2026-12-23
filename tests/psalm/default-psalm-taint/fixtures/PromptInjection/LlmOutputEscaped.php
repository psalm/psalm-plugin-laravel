<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function renderEscapedChatTurn(\Laravel\Ai\Responses\AgentResponse $response): void {
    // Same shape as LlmOutputToHtml.phpt, but routed through Laravel's e() helper.
    // e() is annotated as @psalm-taint-escape html, so no Tainted* issue should fire.
    echo e($response->text);
}
?>
