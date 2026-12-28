<?php declare(strict_types=1);

function taintedCookieHelperName(\Illuminate\Http\Request $request): void {
    /** @var string $name */
    $name = $request->input('cookie_name');
    cookie($name, 'safe-value'); // error: ArgumentTypeCoercion "Argument 1 of cookie expects non-empty-string|null, but parent type string provided", TaintedHeader "Detected tainted header"
}
?>
