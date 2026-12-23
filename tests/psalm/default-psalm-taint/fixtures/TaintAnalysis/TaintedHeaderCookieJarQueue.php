<?php declare(strict_types=1);

function taintedQueueCookie(\Illuminate\Http\Request $request, \Illuminate\Cookie\CookieJar $jar): void {
    /** @var string $value */
    $value = $request->input('cookie_value');
    $jar->queue('preference', $value); // error: TaintedHeader "Detected tainted header"
}
?>
