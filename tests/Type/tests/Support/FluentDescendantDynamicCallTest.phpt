--FILE--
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
        /** @psalm-check-type-exact $_ = Plain&static */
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
    /** @psalm-check-type-exact $_ = Plain */
    return $_;
}

function untagged_grandchild(ChildOfPlain $c): ChildOfPlain
{
    $_ = $c->anything(1);
    /** @psalm-check-type-exact $_ = ChildOfPlain */
    return $_;
}

/**
 * @param Fluent<string, int>|Plain $f
 * @return Fluent<string, int>|Plain
 */
function union(Fluent $f): Fluent
{
    $_ = $f->anything(1);
    /** @psalm-check-type-exact $_ = Fluent<string, int>|Plain */
    return $_;
}

function tagged_stays_sealed(TaggedChildOfPlain $tp, Tagged $t): void
{
    $tp->undeclared();
    $t->undeclared();
}
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDescendantDynamicCall\TaggedChildOfPlain::undeclared does not exist
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDescendantDynamicCall\Tagged::undeclared does not exist
