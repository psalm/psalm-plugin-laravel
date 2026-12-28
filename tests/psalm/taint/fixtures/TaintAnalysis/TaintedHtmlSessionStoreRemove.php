<?php declare(strict_types=1);

function storeSessionData(\Illuminate\Http\Request $request, \Illuminate\Session\Store $session): void {
    $session->push('user_input', $request->input('user_input'));
}

function renderRemovedSessionData(\Illuminate\Session\Store $session): void {
    echo $session->remove('user_input'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
