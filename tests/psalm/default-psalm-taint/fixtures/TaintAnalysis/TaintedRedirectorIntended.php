<?php declare(strict_types=1);

/**
 * OAuth login flow — user controls the fallback redirect URL
 * via a ?redirect_to= query parameter.
 */
function loginRedirect(\Illuminate\Http\Request $request, \Illuminate\Routing\Redirector $redirector): void {
    $fallback = (string) $request->input('redirect_to');
    $redirector->intended($fallback); // error: TaintedRedirect "Detected tainted redirect target"
}
?>
