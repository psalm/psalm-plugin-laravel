<?php declare(strict_types=1);

function leakApiToken(\Illuminate\Auth\TokenGuard $guard): void {
    $token = $guard->getTokenForRequest();

    echo $token; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
