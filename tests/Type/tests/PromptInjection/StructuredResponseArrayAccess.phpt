--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelAiCapability::skipUnlessInstalled();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\StructuredOutput;

/**
 * `$response['summary']` resolves to the `offsetGet()` call the
 * ProvidesStructuredResponse stub sources, so the sugar read is model output like
 * the explicit call. Each read goes to its own per-file sink, because flows that
 * converge on a hop shared with the rest of the batch can be pruned.
 */

/** @psalm-taint-sink html $html */
function structuredSugarSink(string $html): int { return \strlen($html); }

/** @psalm-taint-sink html $html */
function structuredTextSugarSink(string $html): int { return \strlen($html); }

function renderStructuredAgentField(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    structuredSugarSink((string) $response['summary']);
}

function renderStructuredTextField(\Laravel\Ai\Responses\StructuredTextResponse $response): void {
    // Same trait, different hierarchy (TextResponse rather than AgentResponse).
    structuredTextSugarSink((string) $response['summary']);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
