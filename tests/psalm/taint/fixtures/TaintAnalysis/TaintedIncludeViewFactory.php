<?php declare(strict_types=1);

function renderCustomTemplate(\Illuminate\Http\Request $request, \Illuminate\View\Factory $factory): void {
    $template = $request->input('template'); // error: MixedAssignment "Unable to determine the type that $template is being assigned to"
    $factory->file($template); // error: MixedArgument "Argument 1 of Illuminate\View\Factory::file cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", TaintedInclude "Detected tainted code passed to include or similar"
}

// Same call on a contract-typed receiver. Sinks do not cross the interface boundary, so
// this reaches only Contracts/View/Factory.phpstub; it was silent until that stub
// restated file().
function renderCustomTemplateViaContract(\Illuminate\Http\Request $request, \Illuminate\Contracts\View\Factory $factory): void {
    $factory->file((string) $request->input('template')); // error: TaintedFile "Detected tainted file handling", TaintedInclude "Detected tainted code passed to include or similar"
}
?>
