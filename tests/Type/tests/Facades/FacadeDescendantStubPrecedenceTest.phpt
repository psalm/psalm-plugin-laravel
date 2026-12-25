--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;

final class ChildApp extends App {}

final class ChildSchema extends Schema {}

/** A method of the parent's facade stub replaces the `@method` tag the child inherits. */
function child_uses_the_stub_method_of_its_parent(): void
{
    $_environment = ChildApp::environment(['production']);
    /** @psalm-check-type-exact $_environment = bool */
}

/** So does a method of the parent stub's `@mixin` (FacadeStubPrecedenceHandler). */
function child_uses_the_mixin_of_its_parent(): void
{
    $_listing = ChildSchema::getTableListing();
    /** @psalm-check-type-exact $_listing = list<string> */
}
?>
--EXPECTF--
