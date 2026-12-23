<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\TextResponseCollectionTypes;

use Illuminate\Support\Collection;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Responses\StructuredAgentResponse;

function attachInferredStep(StructuredAgentResponse $response, Step $step): void
{
    // Regression for #1426: Collection<0, Step> must satisfy the vendor Collection<int, Step> contract.
    $response->withSteps(new Collection([$step]));
}

/**
 * StructuredAgentResponse inherits these fluent setters and properties from TextResponse. The
 * integration stub must preserve their vendor generic types when it re-declares TextResponse.
 *
 * @param Collection<int, Message> $messages
 * @param Collection<int, ToolCall> $toolCalls
 * @param Collection<int, ToolResult> $toolResults
 * @param Collection<int, Step> $steps
 * @param Collection<int, PendingApproval> $pendingApprovals
 */
function attachResponseContext(
    StructuredAgentResponse $response,
    Collection $messages,
    Collection $toolCalls,
    Collection $toolResults,
    Collection $steps,
    Collection $pendingApprovals,
): void {
    $response
        ->withMessages($messages)
        ->withToolCallsAndResults($toolCalls, $toolResults)
        ->withSteps($steps)
        ->withPendingApprovals($pendingApprovals);

    $_messages = $response->messages;
                                                                        

    $_toolCalls = $response->toolCalls; \Psalm\Testing\assertType('Collection<int, Message>', $_messages);
                                                                          

    $_toolResults = $response->toolResults; \Psalm\Testing\assertType('Collection<int, ToolCall>', $_toolCalls);
                                                                              

    $_steps = $response->steps; \Psalm\Testing\assertType('Collection<int, ToolResult>', $_toolResults);
                                                                  

    $_pendingApprovals = $response->pendingApprovals; \Psalm\Testing\assertType('Collection<int, Step>', $_steps);
                                                                                         \Psalm\Testing\assertType('Collection<int, PendingApproval>', $_pendingApprovals);
}
?>
