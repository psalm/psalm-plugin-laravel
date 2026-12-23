<?php declare(strict_types=1);

function renderPulledSessionData(\Illuminate\Session\Store $session): void {
    echo $session->pull('user_input'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
}
?>
