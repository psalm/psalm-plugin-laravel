<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Zero-argument `response()` is typed as the `Illuminate\Contracts\Routing\ResponseFactory`
 * contract, not the concrete class. Psalm does not propagate taint sinks from an
 * implementation to the interface, so this flow is only visible because the sinks are
 * mirrored onto the contract stub (Contracts/Routing/ResponseFactory.phpstub).
 *
 * `json()` deliberately does NOT sink through this path; its clean counterpart is pinned
 * in SafeResponseFactoryJsonNoHtmlTaint.phpt.
 */

function responseHelperMakeIsTainted(Request $request): void
{
    response()->make($request->input('body')); // error: MixedArgument "Argument 1 of Illuminate\Contracts\Routing\ResponseFactory::make cannot be mixed, expecting array<array-key, mixed>|string", TaintedHtml "Detected tainted HTML"
}
?>
