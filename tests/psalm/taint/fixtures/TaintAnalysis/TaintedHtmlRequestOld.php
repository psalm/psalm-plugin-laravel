<?php declare(strict_types=1);

/**
 * Positive: Request::old() returns tainted flash-session input.
 *
 * Regression guard for the stub-location fix (#824): old() lives on
 * Illuminate\Http\Concerns\InteractsWithFlashData, not on
 * Illuminate\Http\Concerns\InteractsWithInput where the stub used to live.
 */
function renderOldRequestData(\Illuminate\Http\Request $request): void {
    echo $request->old('name'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
