<?php declare(strict_types=1);

function taintedCookieName(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $name */
    $name = $request->input('cookie_name');
    $jar->make($name, 'safe-value'); // error: TaintedHeader "Detected tainted header"
}
?>
