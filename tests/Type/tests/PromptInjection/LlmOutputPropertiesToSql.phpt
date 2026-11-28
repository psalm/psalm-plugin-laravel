--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelAiCapability::skipUnlessInstalled();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\LlmOutputProperties;

// One function per TAINTED_PROPERTIES entry (or per class within the shared `text` entry),
// each expected to raise exactly one TaintedSql. Findings come out in source order, so a
// missing line's position identifies the property that stopped being a source. Psalm 6 carries no
// taint through serialize(), nor through json_encode() of a whole array, so the array properties
// are read per element and the Answer object goes through json_encode().

function stepText(\Laravel\Ai\Responses\AgentResponse $response): void {
    foreach ($response->steps as $step) {
        \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . $step->text);
    }
}

function gatewayStepText(\Laravel\Ai\Gateway\StepResponse $step): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . $step->text);
}

function transcriptionSegmentText(\Laravel\Ai\Responses\Data\TranscriptionSegment $segment): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . $segment->text);
}

function textResponseReasoning(\Laravel\Ai\Responses\TextResponse $response): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM audit WHERE note = ' . $response->reasoning);
}

function streamTextDelta(\Laravel\Ai\Responses\StreamableAgentResponse $stream): void {
    foreach ($stream as $event) {
        if ($event instanceof \Laravel\Ai\Streaming\Events\TextDelta) {
            \Illuminate\Support\Facades\DB::select('SELECT * FROM notes WHERE body = ' . $event->delta);
        }
    }
}

function choiceAnswerChoice(\Laravel\Ai\Responses\Data\ChoiceAnswer $answer): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM topics WHERE slug = ' . $answer->choice);
}

function scoreAnswerLegend(\Laravel\Ai\Responses\Data\ScoreAnswer $answer): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM levels WHERE legend = ' . (string) $answer->legend[0]);
}

// Psalm 6 gap, no finding: `answers` holds Answer objects, and no Psalm 6 form carries the property's
// taint into a sink here (serialize(), json_encode() of the array or of an element). Covered on 3.x
// through answer() below.
function classificationResponseAnswers(\Laravel\Ai\Responses\ClassificationResponse $response): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM topics WHERE answers = ' . (string) \json_encode($response->answers['topic']));
}

function persistAnswer(\Laravel\Ai\Responses\Data\Answer $answer): void {
    \Illuminate\Support\Facades\DB::select('SELECT * FROM topics WHERE answer = ' . (string) \json_encode($answer));
}

function classificationResponseAnswerMethod(\Laravel\Ai\Responses\ClassificationResponse $response): void {
    persistAnswer($response->answer('topic'));
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
