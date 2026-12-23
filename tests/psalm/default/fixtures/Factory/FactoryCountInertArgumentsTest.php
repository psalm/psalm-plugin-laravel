<?php declare(strict_types=1);

namespace App\Sandbox\CountInertArguments;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// A variable argument is inert only when it is a parameter with a DECLARED type that cannot run factory code:
// scalars, null, arrays of them, `Closure`, or a `Model`. Anything else may call back into the factory.

final class User extends Model
{
    use HasFactory;
}

final class Project extends Model
{
}

/**
 * @extends Factory<User>
 * @psalm-suppress UnusedClosureParam, MissingParamType, MixedArgument, InvalidArgument, MixedArgumentTypeCoercion
 */
class F extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    // ----- Inert: declared scalar, null, array shapes, Closure, Model -----
    public function forProject(?Project $project): self
    {
        return $this->state(fn (array $attributes) => ['project_id' => $project?->getKey()]);
    }

    public function withName(string $name): static
    {
        return $this->state(['name' => $name]);
    }

    /** @param array<string, int|null> $attributes */
    public function withShape(array $attributes): static
    {
        return $this->state($attributes);
    }

    /** @param array{a: int, b?: list<string|null>} $attributes */
    public function withKeyed(array $attributes): static
    {
        return $this->state($attributes);
    }

    public function withClosure(Closure $state): static
    {
        return $this->state($state);
    }

    /** @param int|float|bool|null $value */
    public function withDocblock($value): static
    {
        return $this->set('v', $value);
    }

    // ----- Not inert: the argument may run code that bumps the count -----
    public function untyped($value): static
    {
        return $this->state($value);
    }

    public function mixedParam(mixed $value): static
    {
        return $this->state($value);
    }

    public function iterableParam(iterable $values): static
    {
        return $this->state($values);
    }

    /** @param \Illuminate\Support\Collection<array-key, mixed> $models */
    public function reused($models): static
    {
        return $this->recycle($models);
    }

    public function otherObject(\ArrayObject $values): static
    {
        return $this->state($values);
    }

    public function self(): static
    {
        return $this->state($this);
    }

    public function callableParam(callable $state): static
    {
        return $this->state($state);
    }

    public function byRef(array &$state): static
    {
        return $this->state($state);
    }

    /** @param string ...$names */
    public function variadic(string ...$names): static
    {
        return $this->state($names);
    }
}

$_forProject = F::new()->forProject(null)->make();
                                                   \Psalm\Testing\assertType('User', $_forProject);;

$_forProjectMany = F::new()->count(3)->forProject(null)->make();
                                                                        \Psalm\Testing\assertType('Collection<int, User>', $_forProjectMany);;

$_name = F::new()->withName('a')->make();
                                             \Psalm\Testing\assertType('User', $_name);;

$_shape = F::new()->withShape(['a' => 1])->make();
                                              \Psalm\Testing\assertType('User', $_shape);;

$_keyed = F::new()->withKeyed(['a' => 1])->make();
                                              \Psalm\Testing\assertType('User', $_keyed);;

$_closure = F::new()->withClosure(static fn (): array => [])->make();
                                                \Psalm\Testing\assertType('User', $_closure);;

$_docblock = F::new()->withDocblock(1)->make();
                                                 \Psalm\Testing\assertType('User', $_docblock);;

$_untyped = F::new()->untyped([])->make();
                                                                      \Psalm\Testing\assertType('User|Collection<int, User>', $_untyped);;

$_mixed = F::new()->mixedParam([])->make();
                                                                    \Psalm\Testing\assertType('User|Collection<int, User>', $_mixed);;

$_iterable = F::new()->iterableParam([])->make();
                                                                       \Psalm\Testing\assertType('User|Collection<int, User>', $_iterable);;

$_reused = F::new()->reused(new \Illuminate\Support\Collection())->make();
                                                                     \Psalm\Testing\assertType('User|Collection<int, User>', $_reused);;

$_other = F::new()->otherObject(new \ArrayObject())->make();
                                                                    \Psalm\Testing\assertType('User|Collection<int, User>', $_other);;

$_self = F::new()->self()->make();
                                                                   \Psalm\Testing\assertType('User|Collection<int, User>', $_self);;

$_callable = F::new()->callableParam(static fn (): array => [])->make();
                                                                       \Psalm\Testing\assertType('User|Collection<int, User>', $_callable);;

$_arr = [];
$_byRef = F::new()->byRef($_arr)->make();
                                                                    \Psalm\Testing\assertType('User|Collection<int, User>', $_byRef);;

$_variadic = F::new()->variadic('a')->make();
                                                                       \Psalm\Testing\assertType('User|Collection<int, User>', $_variadic);;
?>
