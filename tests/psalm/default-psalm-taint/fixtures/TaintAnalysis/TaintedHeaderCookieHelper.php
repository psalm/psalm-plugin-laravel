<?php declare(strict_types=1);

function taintedCookieHelper(\Illuminate\Http\Request $request): void {
    /** @var string $value */
    $value = $request->input('cookie_value');
    cookie('session_id', $value); // error: TaintedHeader "Detected tainted header"
}
?>
