<?php declare(strict_types=1);

function taintedCookieValue(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $value */
    $value = $request->input('cookie_value');
    $jar->make('session_id', $value); // error: TaintedHeader "Detected tainted header"
}
?>
