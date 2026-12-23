<?php declare(strict_types=1);

namespace App\Sandbox\CountOverridable;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

// A kept count is an answer about the method the receiver's class declares. A subtype that is still `F<null>`
// to the caller may dispatch to an override, so the answer needs every known implementation to keep the count.

final class User extends Model
{
}

/** @extends Factory<User> */
class F extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    public function nativeSelf(): self
    {
        return $this->state([]);
    }

    /** @return self */
    public function docSelf()
    {
        return $this->state([]);
    }

    public function bare(): Factory
    {
        return $this->state([]);
    }

    public function own(): F
    {
        return $this->state([]);
    }

    /** @return static */
    public function staticState()
    {
        return $this->state([]);
    }

    /** @return $this */
    public function thisState()
    {
        return $this;
    }

    public function viaState(): self
    {
        return $this->set('k', 1);
    }

    public function finalSelf(): self
    {
        return $this->state([]);
    }
}

class OverrideChild extends F
{
    #[\Override]
    public function nativeSelf(): F
    {
        return $this->count(2);
    }

    /** @return self */
    #[\Override]
    public function docSelf()
    {
        return $this->count(2);
    }

    #[\Override]
    public function bare(): Factory
    {
        return $this->count(2);
    }

    #[\Override]
    public function own(): F
    {
        return $this->count(2);
    }

    /** @return static */
    #[\Override]
    public function staticState()
    {
        return $this->count(2);
    }

    /**
     * @return $this
     * @psalm-suppress InvalidReturnStatement
     */
    #[\Override]
    public function thisState()
    {
        return $this->count(2);
    }
}

// A descendant that keeps the count in its own override leaves the answer alone; one that takes over `state()` does not.
class KeepingChild extends F
{
    #[\Override]
    public function viaState(): self
    {
        return $this->state(['kept' => true]);
    }
}

/** @param F<null> $f */
function parentReceiver(F $f): void
{
    $_parentSelf = $f->nativeSelf()->make();
                                                                             \Psalm\Testing\assertType('User|Collection<int, User>', $_parentSelf);;

    $_parentDoc = $f->docSelf()->make();
                                                                            \Psalm\Testing\assertType('User|Collection<int, User>', $_parentDoc);;

    $_parentBare = $f->bare()->make();
                                                                               \Psalm\Testing\assertType('Model|Collection<int, Model>', $_parentBare);;

    $_parentOwn = $f->own()->make();
                                                                            \Psalm\Testing\assertType('User|Collection<int, User>', $_parentOwn);;

    $_parentStatic = $f->staticState()->make();
                                                                               \Psalm\Testing\assertType('User|Collection<int, User>', $_parentStatic);;

    $_parentThis = $f->thisState()->make();
                                                                             \Psalm\Testing\assertType('User|Collection<int, User>', $_parentThis);;

    $_parentViaState = $f->viaState()->make();
                                                           \Psalm\Testing\assertType('User', $_parentViaState);;
}

$_direct = OverrideChild::new()->nativeSelf()->make();
                                                                     \Psalm\Testing\assertType('User|Collection<int, User>', $_direct);;

// ----- A descendant overriding a Laravel method the body calls is another dispatch target too -----
/** @extends Factory<User> */
class Base extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    final public function sealed(): self
    {
        return $this->state([]);
    }
}

class StateOverride extends Base
{
    /**
     * @param (callable(array<string, mixed>, Model|null): array<string, mixed>)|array<string, mixed> $state
     * @return static
     */
    #[\Override]
    public function state($state)
    {
        return $this->count(2);
    }
}

/** @param Base<null> $f */
function sealedReceiver(Base $f): void
{
    $_sealed = $f->sealed()->make();
                                                                         \Psalm\Testing\assertType('User|Collection<int, User>', $_sealed);;
}

// ----- Controls: no known descendant overrides it, or the receiver is final -----
class Lonely extends F
{
    public function lonelyOnly(): string
    {
        return 'lonely';
    }
}

final class Sealed extends F
{
    public function sealedOnly(): string
    {
        return 'sealed';
    }
}

/** @param Lonely<null> $f */
function lonely(Lonely $f): void
{
    $_lonelyChild = $f->finalSelf()->lonelyOnly();
                                                          \Psalm\Testing\assertType('string', $_lonelyChild);;

    $_lonely = $f->finalSelf()->make();
                                                   \Psalm\Testing\assertType('User', $_lonely);;
}

/** @param Sealed<null> $f */
function sealedFinal(Sealed $f): void
{
    $_final = $f->nativeSelf()->make();
                                                  \Psalm\Testing\assertType('User', $_final);;

    $_finalChildOnly = $f->bare()->sealedOnly();
                                                             \Psalm\Testing\assertType('string', $_finalChildOnly);;
}

$_finalCounted = Sealed::times(2)->nativeSelf()->make();
                                                                      \Psalm\Testing\assertType('Collection<int, User>', $_finalCounted);;

// ----- Inert arguments: only syntactically inert leaves -----
final class Other
{
    public const KIND = 'other';
}

/** @extends Factory<User> */
final class Args extends Factory
{
    public const KIND = 'args';

    private string $label = 'x';

    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    public function touch(): self
    {
        $this->count = 2;

        return $this;
    }

    public function okClass(): self
    {
        return $this->set('k', Other::class);
    }

    public function okConst(): self
    {
        return $this->set('k', Other::KIND);
    }

    public function okConstFetch(): self
    {
        return $this->set('k', \PHP_INT_MAX);
    }

    public function okNegative(): self
    {
        return $this->set('k', -1);
    }

    public function okArray(): self
    {
        return $this->state(['k' => Other::class, 'n' => [1, 2.5, 'x', true, null], 'c' => fn (): int => 1]);
    }

    public function badThisProperty(): self
    {
        return $this->set('k', $this->label);
    }

    public function badDynamicClass(): self
    {
        return $this->set('k', ($this->touch())::class);
    }

    /** @return static */
    public function badDynamicStatic()
    {
        return $this->set('k', ($this->touch())::class);
    }

    public function badDynamicConst(): self
    {
        return $this->set('k', ($this->touch())::KIND);
    }

    public function badNew(): self
    {
        return $this->set('k', new \stdClass());
    }

    public function badCall(): self
    {
        return $this->set('k', \strlen('x'));
    }

    public function badPropertyBase(): self
    {
        return $this->set('k', $this->touch()->label);
    }

    public function badArrayItem(): self
    {
        return $this->state(['k' => $this->touch()]);
    }

    public function badNegativeCall(): self
    {
        return $this->set('k', -\strlen('x'));
    }
}

$_okClass = Args::times(3)->okClass()->make();
                                                                 \Psalm\Testing\assertType('Collection<int, User>', $_okClass);;

$_okConst = Args::times(3)->okConst()->make();
                                                                 \Psalm\Testing\assertType('Collection<int, User>', $_okConst);;

$_okConstFetch = Args::times(3)->okConstFetch()->make();
                                                                      \Psalm\Testing\assertType('Collection<int, User>', $_okConstFetch);;

$_okNegative = Args::times(3)->okNegative()->make();
                                                                    \Psalm\Testing\assertType('Collection<int, User>', $_okNegative);;

$_okArray = Args::times(3)->okArray()->make();
                                                                 \Psalm\Testing\assertType('Collection<int, User>', $_okArray);;

$_badThisProperty = Args::times(3)->badThisProperty()->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_badThisProperty);;

$_badDynamicClass = Args::new()->badDynamicClass()->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_badDynamicClass);;

$_badDynamicStatic = Args::new()->badDynamicStatic()->make();
                                                                               \Psalm\Testing\assertType('User|Collection<int, User>', $_badDynamicStatic);;

$_badDynamicConst = Args::new()->badDynamicConst()->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_badDynamicConst);;

$_badNew = Args::times(3)->badNew()->make();
                                                                     \Psalm\Testing\assertType('User|Collection<int, User>', $_badNew);;

$_badCall = Args::times(3)->badCall()->make();
                                                                      \Psalm\Testing\assertType('User|Collection<int, User>', $_badCall);;

$_badPropertyBase = Args::new()->badPropertyBase()->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_badPropertyBase);;

$_badArrayItem = Args::new()->badArrayItem()->make();
                                                                           \Psalm\Testing\assertType('User|Collection<int, User>', $_badArrayItem);;

$_badNegativeCall = Args::times(3)->badNegativeCall()->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_badNegativeCall);;
?>
