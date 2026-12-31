<?php declare(strict_types=1);

function setHeaders(\Illuminate\Http\Request $request): \Illuminate\Http\Response {
    $headers = ['X-Custom' => $request->input('x_custom')];
    return response('OK')->withHeaders($headers); // error: TaintedHeader "Detected tainted header"
}
?>
