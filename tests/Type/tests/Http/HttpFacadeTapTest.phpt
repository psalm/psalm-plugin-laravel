--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// PendingRequest is generic (`@template TAsync`) from Laravel 12.43.0; before that there is no bound to mismatch.
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.43.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Psalm forwards `Http::withHeaders()` through the facade's `@mixin PendingRequest` and binds the fluent
 * `$this` to that receiver, so a typed callback of `tap()` matches the facade form like the instance form.
 */
function tap_typed_callback(PendingRequest $pr): void
{
    $_pending = Http::withHeaders([]);
    /** @psalm-check-type-exact $_pending = PendingRequest */

    tap(Http::withHeaders([]), static function (PendingRequest $r): void {
        $r->acceptJson();
    });

    tap($pr->withHeaders([]), static function (PendingRequest $r): void {
        $r->acceptJson();
    });
}
?>
--EXPECTF--
