--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Facades\LexicalFacade;
use App\Services\LexicalBase;
use App\Services\LexicalGrandparent;
use App\Services\LexicalRoot;

/**
 * `self` of a forwarded trait method is the class importing the trait (`LexicalBase`), not the root
 * (`LexicalRoot`) and not the raw `self` that would crash the next call.
 */
function test_trait_self_is_the_importing_class(): array
{
    /** @psalm-check-type-exact $made = LexicalBase */
    $made = LexicalFacade::makeSelf();

    /** @psalm-check-type-exact $list = list<LexicalBase> */
    $list = LexicalFacade::nestedSelf();

    return [$made, $list];
}

/** `parent` is the importing class's parent. */
function test_trait_parent(): LexicalGrandparent
{
    /** @psalm-check-type-exact $parent = LexicalGrandparent */
    $parent = LexicalFacade::parentOf();

    return $parent;
}

/** A facade call proxies to the container-resolved root, so `static` and `$this` are the root, whoever declares them. */
function test_static_is_the_root(): array
{
    /** @psalm-check-type-exact $fluent = LexicalRoot */
    $fluent = LexicalFacade::fluent();

    /** @psalm-check-type-exact $pseudo = LexicalRoot */
    $pseudo = LexicalFacade::pseudoFluent();

    return [$fluent, $pseudo];
}

/** A trait `self` parameter accepts the importing class's instances and rejects the facade itself. */
function test_trait_self_param(): bool
{
    LexicalFacade::accepts(new LexicalFacade());

    return LexicalFacade::accepts(new LexicalRoot());
}

/** An inherited `@method` tag keeps its declaring class as `self`, not the root. */
function test_inherited_method_tag_self_param(): bool
{
    return LexicalFacade::pseudoAccepts(new LexicalBase());
}

/** `@param-closure-this static` binds `$this` to the root, not to the facade. */
function test_closure_this_is_the_root(): void
{
    LexicalFacade::extend('x', function (): string {
        /** @psalm-check-type-exact $self = LexicalRoot */
        $self = $this;

        return $self->rootOnly();
    });
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 1 of App\Facades\LexicalFacade::accepts expects App\Services\LexicalBase, but App\Facades\LexicalFacade provided
