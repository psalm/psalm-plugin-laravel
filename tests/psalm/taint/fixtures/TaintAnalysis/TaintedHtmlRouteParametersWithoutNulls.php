<?php declare(strict_types=1);

function showRouteParams(\Illuminate\Routing\Route $route): void {
    $params = $route->parametersWithoutNulls();
    echo $params['id']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''id'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
