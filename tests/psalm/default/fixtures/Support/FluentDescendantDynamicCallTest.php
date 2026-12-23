<?php declare(strict_types=1);

namespace App\Sandbox\FluentDescendantDynamicCall;

use Illuminate\Support\Fluent;

// A user subclass of `Fluent` without a seal of its own runs `Fluent::__call()`, which accepts any name, so
// FluentDescendantUnsealHandler lifts the `sealAllMethods` default from it. A tagged class stays sealed.

/** @extends Fluent<string, int> */
class Plain extends Fluent
{
    public function viaThis(): static
    {
        $_ = $this->insideThis(1);
                                                         \Psalm\Testing\assertType('Plain&static', $_);
        return $_;
    }
}

final class ChildOfPlain extends Plain {}

/** @method int own() */
final class TaggedChildOfPlain extends Plain {}

/**
 * @method string declaredByTag()
 * @extends Fluent<string, mixed>
 */
final class Tagged extends Fluent {}

function untagged_subclass(Plain $p): Plain
{
    $_ = $p->anything(1);
                                              \Psalm\Testing\assertType('Plain', $_);
    return $_;
}

function untagged_grandchild(ChildOfPlain $c): ChildOfPlain
{
    $_ = $c->anything(1);
                                                     \Psalm\Testing\assertType('ChildOfPlain', $_);
    return $_;
}

/**
 * @param Fluent<string, int>|Plain $f
 * @return Fluent<string, int>|Plain
 */
function union(Fluent $f): Fluent
{
    $_ = $f->anything(1);
                                                                  \Psalm\Testing\assertType('Fluent<string, int>|Plain', $_);
    return $_;
}

function tagged_stays_sealed(TaggedChildOfPlain $tp, Tagged $t): void
{
    $tp->undeclared(); // error: UndefinedMagicMethod "Magic method App\Sandbox\FluentDescendantDynamicCall\TaggedChildOfPlain::undeclared does not exist"
    $t->undeclared(); // error: UndefinedMagicMethod "Magic method App\Sandbox\FluentDescendantDynamicCall\Tagged::undeclared does not exist"
}
?>
