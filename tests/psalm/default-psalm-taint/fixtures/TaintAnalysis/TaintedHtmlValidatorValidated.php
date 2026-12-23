<?php declare(strict_types=1);

/** Validator::validated() is a taint source. */
function renderFromValidator(\Illuminate\Validation\Validator $validator): void {
    echo $validator->validated()['body']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''body'' is risky given expected type 'string'. Consider using isset beforehand."
}
?>
