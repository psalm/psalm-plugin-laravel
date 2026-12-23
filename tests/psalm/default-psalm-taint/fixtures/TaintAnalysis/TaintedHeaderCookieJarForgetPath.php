<?php declare(strict_types=1);

function taintedForgetPath(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $path */
    $path = $request->input('path');
    $jar->forget('safe_name', $path); // error: TaintedHeader "Detected tainted header"
}
?>
