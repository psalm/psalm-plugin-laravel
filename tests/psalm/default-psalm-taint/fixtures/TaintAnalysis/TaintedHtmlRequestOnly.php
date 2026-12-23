<?php declare(strict_types=1);

/**
 * Positive: Request::only() returns a tainted array of input values.
 *
 * Regression guard for the stub-location fix (#823): only() lives on
 * Illuminate\Support\Traits\InteractsWithData in Laravel 11+, not on
 * Illuminate\Http\Concerns\InteractsWithInput. If the @psalm-taint-source
 * annotation ends up on the wrong trait, this test stops firing.
 */
function renderOnlyRequestData(\Illuminate\Http\Request $request): void {
    $data = $request->only(['name']);

    echo $data['name']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''name'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
