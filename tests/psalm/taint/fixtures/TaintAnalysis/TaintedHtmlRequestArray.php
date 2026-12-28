<?php declare(strict_types=1);

function showData(\Illuminate\Http\Request $request): void {
    $items = $request->array('items');

    foreach ($items as $item) { // error: MixedAssignment "Unable to determine the type that $item is being assigned to"
        echo $item; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string"
        break;
    }
}
?>
