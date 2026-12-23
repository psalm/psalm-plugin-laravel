<?php declare(strict_types=1);

/**
 * Controller redirect helpers — user controls the redirect
 * target via request input.
 */
function responseRedirectTo(\Illuminate\Http\Request $request, \Illuminate\Routing\ResponseFactory $response): void {
    $next = (string) $request->input('next');
    $response->redirectTo($next); // error: TaintedRedirect "Detected tainted redirect target"
}

function responseRedirectGuest(\Illuminate\Http\Request $request, \Illuminate\Routing\ResponseFactory $response): void {
    $returnUrl = (string) $request->input('return_url');
    $response->redirectGuest($returnUrl); // error: TaintedRedirect "Detected tainted redirect target"
}

function responseRedirectToIntended(\Illuminate\Http\Request $request, \Illuminate\Routing\ResponseFactory $response): void {
    $fallback = (string) $request->input('fallback');
    $response->redirectToIntended($fallback); // error: TaintedRedirect "Detected tainted redirect target"
}
?>
