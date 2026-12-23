<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Facades\ForwardingFacade;
use App\Facades\MacroableDispatchFacade;
use App\Facades\ReversedForwardingFacade;
use App\Facades\StubbedMacroableFacade;

/** A facade without `@method` tags accepts calls its root forwards through `__call` (#2138). */
function test_forwarding_root(): int
{
    ForwardingFacade::anything();

                                               
    $known = ForwardingFacade::known(); \Psalm\Testing\assertType('int', $known);

    return $known;
}

/** `insteadof` makes the forwarding trait's `__call` win over Macroable's, which is listed first. */
function test_insteadof_forwarder_wins(): void
{
    ReversedForwardingFacade::anything();
}

/** A class stub declares `__call`, but PHP runs Macroable's, which throws for unknown methods. */
function test_stubbed_call_over_macroable_root(): void
{
    StubbedMacroableFacade::bogus(); // error: UndefinedMagicMethod "Magic method App\Facades\StubbedMacroableFacade::bogus does not exist"
}

/** `use Macroable` on the facade replaces `Facade::__callStatic`, so the root is never reached. */
function test_facade_dispatcher_replaced(): void
{
    MacroableDispatchFacade::bogus(); // error: UndefinedMagicMethod "Magic method App\Facades\MacroableDispatchFacade::bogus does not exist"
}
?>
