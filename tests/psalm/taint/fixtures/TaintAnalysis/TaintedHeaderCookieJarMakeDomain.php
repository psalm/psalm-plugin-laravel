<?php declare(strict_types=1);

function taintedCookieDomain(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $domain */
    $domain = $request->input('cookie_domain');
    $jar->make('session_id', 'abc123', 0, '/', $domain); // error: TaintedHeader "Detected tainted header"
}
?>
