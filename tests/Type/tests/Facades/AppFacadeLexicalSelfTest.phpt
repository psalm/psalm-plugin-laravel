--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Facades\LexicalFacade;
use App\Services\LexicalBase;
use App\Services\LexicalRoot;

/** A forwarded trait method's `self` is the class importing the trait, not a class named "self". */
function test_trait_self_is_the_importing_class(): LexicalBase
{
    /** @psalm-check-type-exact $made = LexicalBase */
    $made = LexicalFacade::makeSelf();

    return $made;
}

/** A facade call proxies to the container-resolved root, so `static` is the root, whoever declares it. */
function test_static_is_the_root(): LexicalRoot
{
    /** @psalm-check-type-exact $fluent = LexicalRoot */
    $fluent = LexicalFacade::fluent();

    return $fluent;
}

/**
 * `@param-closure-this static` binds `$this` to the root, not to the facade. Psalm 6 still reports InvalidScope for
 * `$this` in a closure written in a function, whatever its bound `$this` type.
 */
function test_closure_this_is_the_root(): void
{
    LexicalFacade::extend(function (): LexicalRoot {
        /** @psalm-check-type-exact $self = LexicalRoot */
        $self = $this;

        return $self;
    });
}
?>
--EXPECTF--
InvalidScope on line 36: Invalid reference to $this in a non-class context
