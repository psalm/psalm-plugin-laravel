<?php declare(strict_types=1);

function setHeaderKey(\Illuminate\Http\Request $request): \Illuminate\Http\Response {
    $key = $request->input('header_name'); // error: MixedAssignment "Unable to determine the type that $key is being assigned to"
    return response('OK')->header($key, 'static-value'); // error: MixedArgument "Argument 1 of Illuminate\Http\Response::header cannot be mixed, expecting string", TaintedHeader "Detected tainted header"
}
?>
