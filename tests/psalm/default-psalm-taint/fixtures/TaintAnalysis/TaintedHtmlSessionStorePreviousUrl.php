<?php declare(strict_types=1);

function renderPreviousUrl(\Illuminate\Session\Store $session): void {
    echo $session->previousUrl(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
