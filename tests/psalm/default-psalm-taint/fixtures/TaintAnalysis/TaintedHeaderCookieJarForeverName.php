<?php declare(strict_types=1);

function taintedForeverCookieName(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $name */
    $name = $request->input('cookie_name');
    $jar->forever($name, 'safe-value'); // error: TaintedHeader "Detected tainted header"
}
?>
