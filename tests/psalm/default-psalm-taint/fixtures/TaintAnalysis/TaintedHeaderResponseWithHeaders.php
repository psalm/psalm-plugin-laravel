<?php declare(strict_types=1);

function setHeaders(\Illuminate\Http\Request $request) { // error: MissingReturnType "Method setHeaders does not have a return type, expecting Illuminate\Http\Response"
    $headers = ['X-Custom' => $request->input('x_custom')];
    return response('OK')->withHeaders($headers); // error: TaintedHeader "Detected tainted header"
}
?>
