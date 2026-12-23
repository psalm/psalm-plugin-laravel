<?php declare(strict_types=1);

function it_returns_all_headers(\Illuminate\Http\Request $request): array {
    return $request->header();
};

function it_returns_one_header(\Illuminate\Http\Request $request): ?string {
    return $request->header('Accept');
};

/**
 * route()'s second parameter used to be constrained `@template TDefault of object`,
 * which false-positived on any ordinary scalar/null default (Argument 2 ... expects
 * object). Locks in that plain scalar and null defaults are accepted, and that the
 * with-args return includes the resolved default's own type plus the bare `object`
 * case for a route-model-bound parameter.
 */
function it_accepts_non_object_route_defaults(\Illuminate\Http\Request $request): void {
    $_stringDefault = $request->route('id', 'fallback-string');
                                                                       

    $_intDefault = $request->route('id', 0); \Psalm\Testing\assertType('object|string|null', $_stringDefault);
                                                                      

    $_noDefault = $request->route('id'); \Psalm\Testing\assertType('0|null|object|string', $_intDefault);
                                                                    \Psalm\Testing\assertType('null|object|string', $_noDefault);
}
?>
