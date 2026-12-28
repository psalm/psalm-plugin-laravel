<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\Transcripts;

function searchTranscript(\Laravel\Ai\Responses\TranscriptionResponse $transcription): void {
    // The audio was uploaded by a user, so the transcript is attacker-authored text
    // that a speech model merely re-typed. TranscriptionResponse sits in its own
    // hierarchy (it does not extend TextResponse), so LlmOutputTaintHandler needs it
    // listed explicitly for the $text read to carry taint.
    \Illuminate\Support\Facades\DB::select($transcription->text); // error: TaintedSql "Detected tainted SQL"
}
?>
