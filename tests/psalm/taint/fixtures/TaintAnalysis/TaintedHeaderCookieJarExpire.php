<?php declare(strict_types=1);

function taintedExpireCookie(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $name */
    $name = $request->input('cookie_name');
    $jar->expire($name); // error: TaintedHeader "Detected tainted header"
}
?>
