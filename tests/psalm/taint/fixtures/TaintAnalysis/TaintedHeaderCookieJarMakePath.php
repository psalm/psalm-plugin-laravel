<?php declare(strict_types=1);

function taintedCookiePath(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $path */
    $path = $request->input('cookie_path');
    $jar->make('session_id', 'abc123', 0, $path); // error: TaintedHeader "Detected tainted header"
}
?>
