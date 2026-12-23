<?php declare(strict_types=1);

function storeProfile(\Illuminate\Http\Request $request, \Illuminate\Session\Store $session): void {
    $session->now('name', $request->input('name'));
}

function renderOnlySessionData(\Illuminate\Session\Store $session): void {
    $data = $session->only(['name']);

    echo $data['name']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''name'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
