<?php declare(strict_types=1);

function taintedExpireDomain(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $domain */
    $domain = $request->input('domain');
    $jar->expire('safe_name', '/', $domain); // error: TaintedHeader "Detected tainted header"
}
?>
