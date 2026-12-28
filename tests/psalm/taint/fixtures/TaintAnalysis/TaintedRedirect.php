<?php declare(strict_types=1);

function loginRedirect(\Illuminate\Http\Request $request): void {
    $returnUrl = $request->input('return_url'); // error: MixedAssignment "Unable to determine the type that $returnUrl is being assigned to"
    redirect($returnUrl); // error: MixedArgument "Argument 1 of redirect cannot be mixed, expecting null|string", TaintedRedirect "Detected tainted redirect target"
}
?>
