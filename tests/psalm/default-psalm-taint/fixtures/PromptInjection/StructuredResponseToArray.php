<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\StructuredExport;

function serializeStructuredPayload(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    // toJson(), jsonSerialize() and __toString() all hand back the same decoded model
    // output. The keys came from the app's schema, the values did not.
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . $response->toJson()); // error: TaintedSql "Detected tainted SQL"
}

function jsonSerializeStructuredPayload(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . (string) $response->jsonSerialize()); // error: TaintedSql "Detected tainted SQL"
}

function castStructuredPayload(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    // StructuredAgentResponse overrides AgentResponse::__toString() to serialize
    // $structured, which drops the parent stub's source annotation.
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . (string) $response); // error: TaintedSql "Detected tainted SQL"
}

function offsetGetStructuredPayload(\Laravel\Ai\Responses\StructuredAgentResponse $response): void {
    // The sugar form `$response['body']` is pinned by StructuredResponseArrayAccess.phpt.
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . (string) $response->offsetGet('body')); // error: TaintedSql "Detected tainted SQL"
}
?>
