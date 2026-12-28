<?php declare(strict_types=1);

/**
 * Positive: Request::except() returns a tainted array of the remaining input.
 *
 * Regression guard for the stub-location fix (#823): except() lives on
 * Illuminate\Support\Traits\InteractsWithData in Laravel 11+.
 */
function renderExceptRequestData(\Illuminate\Http\Request $request): void {
    $data = $request->except(['password']);

    echo $data['name']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''name'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
