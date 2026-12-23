<?php declare(strict_types=1);

function taintedForgetCookie(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $name */
    $name = $request->input('cookie_name');
    $jar->forget($name); // error: TaintedHeader "Detected tainted header"
}
?>
