<?php declare(strict_types=1);

function staticHeaders(): \Illuminate\Http\Response {
    return response('OK')
        ->header('X-Custom', 'static-value')
        ->withHeaders(['Content-Type' => 'application/json']);
}
?>
