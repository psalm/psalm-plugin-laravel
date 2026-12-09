--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Facades\LexicalFacade;
use App\Facades\TraitReturnFacade;
use App\Services\LexicalBase;
use App\Services\LexicalGrandparent;
use App\Services\LexicalRoot;
use App\Services\TraitReturnService;

/**
 * A forwarded trait method declares `self`; the facade call must answer with the root class
 * (the trait's user), not the raw `self`, which the next call would look up as a class named "self".
 */
function test_trait_self_is_the_root_class(): string
{
    /** @psalm-check-type-exact $native = TraitReturnService */
    $native = TraitReturnFacade::nativeSelf();

    /** @psalm-check-type-exact $docblock = TraitReturnService */
    $docblock = TraitReturnFacade::docblockSelf();

    return $native->log() . $docblock->log();
}

/** A facade call proxies to the container-resolved instance, so `static` and `$this` are the plain root class. */
function test_trait_static_and_this_are_the_root_class(): string
{
    /** @psalm-check-type-exact $static = TraitReturnService */
    $static = TraitReturnFacade::nativeStatic();

    /** @psalm-check-type-exact $this_ = TraitReturnService */
    $this_ = TraitReturnFacade::docblockThis();

    return $static->log() . $this_->log();
}

/** `self` nested inside a generic return is expanded too. */
function test_nested_trait_self(): int
{
    /** @psalm-check-type-exact $list = list<TraitReturnService> */
    $list = TraitReturnFacade::nestedSelf();

    return \count($list);
}

/** The root's class-level `@method static` tag forwards through the same provider, so `static` there is the root. */
function test_root_method_tag_static(): string
{
    /** @psalm-check-type-exact $pseudo = TraitReturnService */
    $pseudo = TraitReturnFacade::pseudoStatic();

    return $pseudo->log();
}

/**
 * `self` is the class importing the trait (`LexicalBase`), not the root (`LexicalRoot`): a value the
 * method built with `new self()` has no root-only members.
 */
function test_trait_self_is_the_importing_class(): void
{
    /** @psalm-check-type-exact $made = LexicalBase */
    $made = LexicalFacade::makeSelf();

    $made->rootOnly();
}

/** `parent` is the importing class's parent. */
function test_trait_parent(): string
{
    /** @psalm-check-type-exact $parent = LexicalGrandparent */
    $parent = LexicalFacade::parentOf();

    return $parent->grand();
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
?>
--EXPECTF--
UndefinedMethod on line %d: Method App\Services\LexicalBase::rootOnly does not exist
InvalidArgument on line %d: Argument 1 of App\Facades\LexicalFacade::accepts expects App\Services\LexicalBase, but App\Facades\LexicalFacade provided
