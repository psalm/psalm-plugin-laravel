<?php
// psalm-tester: requires laravel/framework >=12.43.0
declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Psalm forwards `Http::withHeaders()` through the facade's `@mixin PendingRequest` and binds the fluent
 * `$this` to that receiver, so a typed callback of `tap()` matches the facade form like the instance form.
 */
function tap_typed_callback(PendingRequest $pr): void
{
    $_pending = Http::withHeaders([]);
                                                             

    tap(Http::withHeaders([]), static function (PendingRequest $r): void {
        $r->acceptJson();
    }); \Psalm\Testing\assertType('PendingRequest', $_pending);

    tap($pr->withHeaders([]), static function (PendingRequest $r): void {
        $r->acceptJson();
    });
}
?>
