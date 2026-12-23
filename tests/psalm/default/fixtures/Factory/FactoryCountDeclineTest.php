<?php declare(strict_types=1);

namespace App\Sandbox\CountDecline;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// A count the plugin cannot see for certain keeps the union, never a false single model or Collection.

final class User extends Model
{
    use HasFactory;

    /** @var class-string<UserFactory> */
    protected static $factory = UserFactory::class;
}

/** @extends Factory<User> */
class UserFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @return static */
    public function admin()
    {
        return $this->state(['admin' => true]);
    }
}

final class Other extends Model
{
    use HasFactory;

    /** @var class-string<OtherFactory> */
    protected static $factory = OtherFactory::class;
}

/** @extends Factory<Other> */
final class OtherFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

// ----- User overrides own the return type, the plugin declines -----
/** @extends Factory<User> */
final class OverridingFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @return static */
    #[\Override]
    public function count(?int $count)
    {
        return $this;
    }

    /**
     * @param (callable(array<string, mixed>): array<string, mixed>)|array<string, mixed> $attributes
     * @return static
     */
    #[\Override]
    public static function new($attributes = [])
    {
        return new self();
    }

    /**
     * @param array<string, mixed> ...$sequence
     * @return static
     */
    #[\Override]
    public function forEachSequence(...$sequence)
    {
        return $this;
    }
}

$_overrideCount = (new OverridingFactory())->count(3)->make();
                                                                            \Psalm\Testing\assertType('User|Collection<int, User>', $_overrideCount);;

$_overrideNew = OverridingFactory::new()->make();
                                                                          \Psalm\Testing\assertType('User|Collection<int, User>', $_overrideNew);;

$_overrideSequence = (new OverridingFactory())->forEachSequence(['a' => 1])->make();
                                                                               \Psalm\Testing\assertType('User|Collection<int, User>', $_overrideSequence);;

final class Overriding extends Model
{
    use HasFactory;

    /**
     * @param int|null $count
     * @param array<string, mixed> $state
     * @return UserFactory<int|null>
     */
    public static function factory($count = null, $state = [])
    {
        return UserFactory::new();
    }
}

$_overrideFactory = Overriding::factory(3)->make();
                                                                              \Psalm\Testing\assertType('User|Collection<int, User>', $_overrideFactory);;

// ----- An explicit second template argument is the user's contract and is left alone -----
/** @extends Factory<User, null> */
final class SingleFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

/** @extends Factory<User, int> */
final class ManyFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

$_singleNew = SingleFactory::new()->make();
                                                  \Psalm\Testing\assertType('User', $_singleNew);;

$_singleCounted = SingleFactory::new()->count(3)->make();
                                                                       \Psalm\Testing\assertType('Collection<int, User>', $_singleCounted);;

$_manyNew = ManyFactory::new()->make();
                                                                 \Psalm\Testing\assertType('Collection<int, User>', $_manyNew);;

$_manySequence = ManyFactory::new()->forEachSequence(['a' => 1])->make();
                                                                      \Psalm\Testing\assertType('Collection<int, User>', $_manySequence);;

// ----- forEachSequence() counts the factory even where the plugin does not own the count -----
$_singleSequence = SingleFactory::new()->forEachSequence(['a' => 1])->make();
                                                                        \Psalm\Testing\assertType('Collection<int, User>', $_singleSequence);;

/** @extends Factory<User, null> */
final class GatedSingleFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /**
     * @param mixed $state
     * @return static
     */
    #[\Override]
    public function state($state)
    {
        return new static(2);
    }
}

/** @extends Factory<User, null> */
final class CountOverridingSingleFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @return static */
    #[\Override]
    public function count(?int $count)
    {
        return $this;
    }
}

// A factory that overrides how the count is kept keeps the unknown count, never the plural one.
$_gatedSequence = GatedSingleFactory::new()->forEachSequence(['a' => 1])->make();
                                                                            \Psalm\Testing\assertType('User|Collection<int, User>', $_gatedSequence);;

$_gatedCount = GatedSingleFactory::new()->count(3)->make();
                                                                         \Psalm\Testing\assertType('User|Collection<int, User>', $_gatedCount);;

$_countOverrideSequence = CountOverridingSingleFactory::new()->forEachSequence(['a' => 1])->make();
                                                                                    \Psalm\Testing\assertType('User|Collection<int, User>', $_countOverrideSequence);;

// ----- Model::factory() where the bound or discovered factory has an explicit count contract -----
final class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;
}

/** @extends Factory<Order, null> */
final class OrderFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class Solo extends Model
{
    use HasFactory;

    /** @var class-string<SoloFactory> */
    protected static $factory = SoloFactory::class;
}

/** @extends Factory<Solo, null> */
final class SoloFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

$_boundMany = Order::factory(3)->make();
                                                                    \Psalm\Testing\assertType('Collection<int, Order>', $_boundMany);;

$_boundSolo = Order::factory()->make();
                                                   \Psalm\Testing\assertType('Order', $_boundSolo);;

$_boundState = Order::factory(['a' => 1])->make();
                                                    \Psalm\Testing\assertType('Order', $_boundState);;

$_boundStateClosure = Order::factory(static fn (array $attributes): array => $attributes)->make();
                                                           \Psalm\Testing\assertType('Order', $_boundStateClosure);;

/** @var int|null $maybeCount */
$maybeCount = random_int(0, 1) === 0 ? null : 3;
$_boundUnknown = Order::factory($maybeCount)->make();
                                                                             \Psalm\Testing\assertType('Order|Collection<int, Order>', $_boundUnknown);;

$_discoveredMany = Solo::factory(3)->make();
                                                                        \Psalm\Testing\assertType('Collection<int, Solo>', $_discoveredMany);;

$_discoveredSolo = Solo::factory()->make();
                                                       \Psalm\Testing\assertType('Solo', $_discoveredSolo);;

$_discoveredUnknown = Solo::factory($maybeCount)->make();
                                                                                \Psalm\Testing\assertType('Solo|Collection<int, Solo>', $_discoveredUnknown);;

// A factory that declares a Laravel method has the default count and stays the concrete class, custom methods included.
final class Gated extends Model
{
    use HasFactory;

    /** @var class-string<GatedFactory> */
    protected static $factory = GatedFactory::class;
}

/** @extends Factory<Gated> */
final class GatedFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /**
     * @param mixed $state
     * @return static
     */
    #[\Override]
    public function state($state)
    {
        return new static(2);
    }

    /** @return static */
    public function paid()
    {
        return $this;
    }
}

$_gatedModel = Gated::factory(3)->paid()->make();
                                                                           \Psalm\Testing\assertType('Gated|Collection<int, Gated>', $_gatedModel);;

// ----- Late static binding: a subclass may preset a count, so a non-final class answers the union -----
/** @var class-string<UserFactory> $factoryClass */
$factoryClass = UserFactory::class;
$_classStringNew = $factoryClass::new()->make();
                                                                             \Psalm\Testing\assertType('User|Collection<int, User>', $_classStringNew);;

$_classStringTimes = $factoryClass::times(3)->make();
                                                                          \Psalm\Testing\assertType('Collection<int, User>', $_classStringTimes);;

abstract class Entity extends Model
{
    use HasFactory;

    public static function viaStatic(): void
    {
        $_factory = static::factory(3);
        /** @psalm-trace $_factory */; // error: Trace "$_factory: Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\Entity, int<2, max>|null>"
    }
}

final class Leaf extends Model
{
    use HasFactory;

    public static function viaStatic(): void
    {
        $_factory = static::factory(3);
        /** @psalm-trace $_factory */; // error: Trace "$_factory: Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\Leaf, int<2, max>|null>"
    }
}

/** @var class-string<Entity> $entityClass */
$entityClass = Entity::class;
$_entityFactory = $entityClass::factory(3);
/** @psalm-trace $_entityFactory */; // error: Trace "$_entityFactory: Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\Entity, int<2, max>|null>"

/** @var class-string<Leaf> $leafClass */
$leafClass = Leaf::class;
$_leafFactory = $leafClass::factory(3);
/** @psalm-trace $_leafFactory */; // error: Trace "$_leafFactory: Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\Leaf, int<2, max>|null>"

// ----- Unions of receivers: each atomic keeps its own answer -----
/** @var UserFactory|OtherFactory $either */
$either = new UserFactory();
$_eitherCount = $either->count(3)->make();
                                                                                            \Psalm\Testing\assertType('Collection<int, User>|Collection<int, Other>', $_eitherCount);;

$_eitherDefault = $either->make();
                                                                                                         \Psalm\Testing\assertType('User|Collection<int, User>|Other|Collection<int, Other>', $_eitherDefault);;

/** @var User|Other $model */
$model = new User();
$_modelUnion = $model::factory(3)->make();
                                                                                           \Psalm\Testing\assertType('Collection<int, User>|Collection<int, Other>', $_modelUnion);;

$_conditional = (random_int(0, 1) === 0 ? User::factory(3) : User::factory())->make();
                                                                          \Psalm\Testing\assertType('User|Collection<int, User>', $_conditional);;

// ----- A factory received through a parameter keeps the default union, count() still narrows it -----
function bareParameter(UserFactory $factory): void
{
    $_made = $factory->make();
                                                                       \Psalm\Testing\assertType('User|Collection<int, User>', $_made);;

    $_counted = $factory->count(2)->admin()->make();
                                                                     \Psalm\Testing\assertType('Collection<int, User>', $_counted);;
}

/** @param Factory<User> $factory */
function baseParameter(Factory $factory): void
{
    $_counted = $factory->count(2)->make();
                                                                     \Psalm\Testing\assertType('Collection<int, User>', $_counted);;

    $_sequence = $factory->forEachSequence(['a' => 1])->make();
                                                                      \Psalm\Testing\assertType('Collection<int, User>', $_sequence);;
}

// ----- The counted factory is accepted where its count fits, rejected where it does not -----
/** @param Factory<User, null> $factory */
function acceptsSingle(Factory $factory): void
{
    $factory->make();
}

/** @param Factory<User, int> $factory */
function acceptsCounted(Factory $factory): void
{
    $factory->make();
}

function acceptsConcrete(UserFactory $factory): void
{
    $factory->make();
}

acceptsSingle(User::factory());
acceptsCounted(User::factory(3));
acceptsConcrete(User::factory(3));
acceptsConcrete(User::factory());

// Rejected: a plural factory is not a single one, a single factory is not a counted one.
acceptsSingle(User::factory(3)); // error: InvalidArgument "Argument 1 of App\Sandbox\CountDecline\acceptsSingle expects Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\User, null>, but App\Sandbox\CountDecline\UserFactory<int<2, max>> provided"
acceptsCounted(User::factory()); // error: InvalidArgument "Argument 1 of App\Sandbox\CountDecline\acceptsCounted expects Illuminate\Database\Eloquent\Factories\Factory<App\Sandbox\CountDecline\User, int>, but App\Sandbox\CountDecline\UserFactory<null> provided"

// ----- Closures that receive the factory keep the concrete class -----
$_when = User::factory(3)->when(true, static fn (UserFactory $factory): UserFactory => $factory->admin())->create();
                                                              \Psalm\Testing\assertType('Collection<int, User>', $_when);;

$_whenInferred = User::factory(3)->when(true, static fn ($factory) => $factory->admin())->create();
                                                                      \Psalm\Testing\assertType('Collection<int, User>', $_whenInferred);;
?>
