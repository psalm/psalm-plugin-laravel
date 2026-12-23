<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\StructuredOutput;

/**
 * `$response['summary']` resolves to the `offsetGet()` call the
 * ProvidesStructuredResponse stub sources, so the sugar read is model output like
 * the explicit call. Each read goes to its own per-file sink, because flows that
 * converge on a hop shared with the rest of the batch can be pruned.
 */

/** @psalm-taint-sink html $html */
function structuredSugarSink(string $html): int { return \strlen($html); } // error: TaintedHtml "Detected tainted HTML"

/** @psalm-taint-sink html $html */
function structuredTextSugarSink(string $html): int { return \strlen($html); } // error: TaintedHtml "Detected tainted HTML"

function renderStructuredAgentField(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    structuredSugarSink((string) $response['summary']);
}

function renderStructuredTextField(\Laravel\Ai\Responses\StructuredTextResponse $response): void {
    // Same trait, different hierarchy (TextResponse rather than AgentResponse).
    structuredTextSugarSink((string) $response['summary']);
}
?>
