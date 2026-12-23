<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Facades\LexicalFacade;
use App\Services\LexicalBase;
use App\Services\LexicalRoot;

/** A forwarded trait method's `self` is the class importing the trait, not a class named "self". */
function test_trait_self_is_the_importing_class(): LexicalBase
{
                                                      
    $made = LexicalFacade::makeSelf(); \Psalm\Testing\assertType('LexicalBase', $made);

    return $made;
}

/** A facade call proxies to the container-resolved root, so `static` is the root, whoever declares it. */
function test_static_is_the_root(): LexicalRoot
{
                                                        
    $fluent = LexicalFacade::fluent(); \Psalm\Testing\assertType('LexicalRoot', $fluent);

    return $fluent;
}

/** `@param-closure-this static` binds `$this` to the root, not to the facade. */
function test_closure_this_is_the_root(): void
{
    LexicalFacade::extend(function (): LexicalRoot {
                                                          
        $self = $this; \Psalm\Testing\assertType('LexicalRoot', $self);

        return $self;
    });
}
?>
