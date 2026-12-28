<?php declare(strict_types=1);

function setHeader(\Illuminate\Http\Request $request) { // error: MissingReturnType "Method setHeader does not have a return type, expecting Illuminate\Http\Response"
    $value = $request->input('x_custom'); // error: MixedAssignment "Unable to determine the type that $value is being assigned to"
    return response('OK')->header('X-Custom', $value); // error: MixedArgument "Argument 2 of Illuminate\Http\Response::header cannot be mixed, expecting array<array-key, mixed>|string", TaintedHeader "Detected tainted header"
}
?>
