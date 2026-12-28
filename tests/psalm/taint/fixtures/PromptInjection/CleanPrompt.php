<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\Agents;

final class SummariesAgent
{
    use \Laravel\Ai\Promptable;
}

function summarizeWeather(): \Laravel\Ai\Responses\AgentResponse {
    return (new SummariesAgent())->prompt('Describe the weather in Paris in one sentence.');
}
?>
