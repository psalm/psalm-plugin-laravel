<?php declare(strict_types=1);

namespace App\Sandbox\RedirectResponseDynamicWithDecline;

use Illuminate\Http\RedirectResponse;

// Declines: Psalm resolves or reports the call as without RedirectWithMethodProvider. RedeclaredClassSealHandler
// restores the `sealAllMethods` default on `RedirectResponse`, so a name `__call` throws for is reported.

/** @method int withTagged(string $label) */
abstract class Tagged extends RedirectResponse {}

abstract class OwnCall extends RedirectResponse
{
    /**
     * @param string $method
     * @param array<array-key, mixed> $parameters
     */
    #[\Override]
    public function __call($method, $parameters): int
    {
        return 1;
    }
}

/** @method int withTagged(string $label) */
interface TaggedContract {}

abstract class ImplementsTagged extends RedirectResponse implements TaggedContract {}

final class MixinTarget
{
    public function withMixed(string $label): int
    {
        return \strlen($label);
    }
}

/** @mixin MixinTarget */
abstract class WithMixin extends RedirectResponse {}

abstract class ChildOfWithMixin extends WithMixin {}

/** @mixin MixinTarget */
trait HostsMixin {}

abstract class WithTraitMixin extends RedirectResponse
{
    use HostsMixin;
}

interface HasWithFoo
{
    public function withFoo(int $x): int;
}

/** @method int withTagged() */
interface TaggedNoArgument {}

/** @mixin MixinTarget */
interface MixinContract {}

abstract class MixinMarker
{
    use HostsMixin;
}

abstract class LeavesWithFooUnimplemented implements HasWithFoo {}

abstract class RealWith extends RedirectResponse
{
    public function withReal(int $a, int $b): int
    {
        return $a + $b;
    }
}

/** The prefix test is case-sensitive, and any other name throws BadMethodCallException. */
function not_the_dynamic_form(RedirectResponse $r): array
{
    $capital = $r->WithFoo(1); // error: MixedAssignment "Unable to determine the type that $capital is being assigned to", UndefinedMagicMethod "Magic method Illuminate\Http\RedirectResponse::withfoo does not exist"
                                                   
    $other = $r->foo(); \Psalm\Testing\assertType('mixed', $capital); // error: MixedAssignment "Unable to determine the type that $other is being assigned to", UndefinedMagicMethod "Magic method Illuminate\Http\RedirectResponse::foo does not exist"
                                                  \Psalm\Testing\assertType('mixed', $other);
    return [$capital, $other];
}

/** `$parameters[0]` is read unconditionally; further arguments are ignored. */
function argument_count(RedirectResponse $r): void
{
    $r->withNothing(); // error: TooFewArguments "Too few arguments for Illuminate\Http\RedirectResponse::withnothing - expecting value to be passed"
    $r->withTwo(1, 2); // error: TooManyArguments "Too many arguments for Illuminate\Http\RedirectResponse::withtwo - expecting 1 but saw 2"
}

/** A boot macro, a `@method` tag and a real method own their name and keep their signature. */
function owned_names(RedirectResponse $r, Tagged $t, OwnCall $o, RealWith $w): void
{
    $r->withFixtureMacro(1); // error: InvalidArgument "Argument 1 of withFixtureMacro expects string, but 1 provided"
    $t->withTagged(1); // error: InvalidArgument "Argument 1 of withTagged expects string, but 1 provided"
    $w->withReal('a', 2); // error: InvalidArgument "Argument 1 of App\Sandbox\RedirectResponseDynamicWithDecline\RealWith::withReal expects int, but 'a' provided"
    $o->withFoo(1); // error: UndefinedMagicMethod "Magic method App\Sandbox\RedirectResponseDynamicWithDecline\OwnCall::withfoo does not exist"
}

/** An interface `@method` and a `@mixin`, own or inherited, keep Psalm's own resolution. */
function interface_and_mixin(ImplementsTagged $i, WithMixin $m, ChildOfWithMixin $c, WithTraitMixin $t): int
{
    $tagged = $i->withTagged('x');
                                                
    $mixed = $m->withMixed('x'); \Psalm\Testing\assertType('int', $tagged);
                                               
    $inherited = $c->withMixed('x'); \Psalm\Testing\assertType('int', $mixed);
                                                   
    $viaTrait = $t->withMixed('x'); \Psalm\Testing\assertType('int', $inherited);
                                                   \Psalm\Testing\assertType('int', $viaTrait);
    return $tagged + $mixed + $inherited + $viaTrait;
}

/**
 * Another intersection part that owns the name keeps its own signature and return.
 *
 * @param HasWithFoo&RedirectResponse $real
 * @param RedirectResponse&HasWithFoo $realSecond
 * @param TaggedNoArgument&RedirectResponse $tagged
 */
function intersection_part_owns_the_name(RedirectResponse $real, RedirectResponse $realSecond, RedirectResponse $tagged): int
{
    $a = $real->withFoo(1);
                                           
    $b = $realSecond->withFoo(1); \Psalm\Testing\assertType('int', $a);
                                           
    $c = $tagged->withTagged(); \Psalm\Testing\assertType('int', $b);
                                            \Psalm\Testing\assertType('int', $c);
    return $a + $b + $c;
}

/**
 * The same when the other part reaches a `@mixin` (own, or through a trait) or is an abstract class that leaves an
 * interface method of that name unimplemented.
 *
 * @param MixinContract&RedirectResponse $contract
 * @param MixinMarker&RedirectResponse $marker
 * @param LeavesWithFooUnimplemented&RedirectResponse $abstract
 */
function intersection_part_reaches_the_name(RedirectResponse $contract, RedirectResponse $marker, RedirectResponse $abstract): int
{
    $a = $contract->withMixed('x');
                                           
    $b = $marker->withMixed('x'); \Psalm\Testing\assertType('int', $a);
                                           
    $c = $abstract->withFoo(1); \Psalm\Testing\assertType('int', $b);
                                            \Psalm\Testing\assertType('int', $c);
    return $a + $b + $c;
}
?>
