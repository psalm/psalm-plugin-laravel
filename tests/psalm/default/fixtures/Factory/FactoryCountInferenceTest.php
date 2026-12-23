<?php declare(strict_types=1);

namespace App\Sandbox\CountInference;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    /** @return $this */
    public function thisAdmin()
    {
        return $this;
    }

    public function nativeStatic(): static
    {
        return $this->state(['admin' => true]);
    }

    public function nativeSelf(): self
    {
        return new self();
    }
}

final class AdminUserFactory extends UserFactory
{
    /** @return static */
    public function superAdmin()
    {
        return $this->state(['super' => true]);
    }
}

/**
 * @template TModel of Model
 * @extends Factory<TModel>
 */
abstract class AbstractGenericFactory extends Factory
{
    /** @return static */
    public function common()
    {
        return $this->state(['common' => true]);
    }
}

final class Thing extends Model
{
}

/** @extends AbstractGenericFactory<Thing> */
final class ThingFactory extends AbstractGenericFactory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @return static */
    public function special()
    {
        return $this->state(['special' => true]);
    }
}

// ----- A model that binds the factory explicitly with `@use HasFactory<OrderFactory>` -----
final class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;
}

/** @extends Factory<Order> */
final class OrderFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    /** @return static */
    public function paid()
    {
        return $this->state(['paid' => true]);
    }
}

// ----- factory(): the argument decides, the receiver keeps the concrete class -----
$_none = User::factory()->make();
                                             \Psalm\Testing\assertType('User', $_none);;

$_null = User::factory(null)->make();
                                             \Psalm\Testing\assertType('User', $_null);;

$_stateArray = User::factory(['admin' => true])->make();
                                                   \Psalm\Testing\assertType('User', $_stateArray);;

$_stateClosure = User::factory(static fn (array $attributes): array => $attributes)->make();
                                                     \Psalm\Testing\assertType('User', $_stateClosure);;

$_stateNamed = User::factory(state: ['admin' => true])->make();
                                                   \Psalm\Testing\assertType('User', $_stateNamed);;

$_three = User::factory(3)->create();
                                                               \Psalm\Testing\assertType('Collection<int, User>', $_three);;

// Laravel counts a numeric string at runtime (`is_numeric($count)`), and the plugin infers the plural result for it,
// but HasFactory::factory() documents `$count` as `int|array|callable|null`. Psalm 7.10 reports the documented
// contract violation (InvalidArgument below); the inference is pinned regardless.
$_numericString = User::factory('3')->create(); // error: InvalidArgument "Argument 1 of App\Sandbox\CountInference\User::factory expects"
                                                                       \Psalm\Testing\assertType('Collection<int, User>', $_numericString);;

$_countNamed = User::factory(count: 3)->create();
                                                                    \Psalm\Testing\assertType('Collection<int, User>', $_countNamed);;

$_zero = User::factory(0)->create();
                                                              \Psalm\Testing\assertType('Collection<int, User>', $_zero);;

$_one = User::factory(1)->create();
                                                             \Psalm\Testing\assertType('Collection<int, User>', $_one);;

// ----- Non-literal arguments follow is_numeric() -----
$int = random_int(0, 5);
$_int = User::factory($int)->create();
                                                             \Psalm\Testing\assertType('Collection<int, User>', $_int);;

// The declared `factory()` parameter is `int|null|array|callable`; Laravel's runtime accepts any is_numeric() value.
/** @var float $float */
$float = 2.0;
/** @psalm-suppress InvalidArgument */
$_float = User::factory($float)->create();
                                                               \Psalm\Testing\assertType('Collection<int, User>', $_float);;

/** @var numeric-string $numeric */
$numeric = '3';
/** @psalm-suppress InvalidArgument */
$_numeric = User::factory($numeric)->create();
                                                                 \Psalm\Testing\assertType('Collection<int, User>', $_numeric);;

/** @var bool $bool */
$bool = true;
/** @psalm-suppress InvalidArgument */
$_bool = User::factory($bool)->make();
                                             \Psalm\Testing\assertType('User', $_bool);;

/** @var array<string, mixed> $array */
$array = [];
$_array = User::factory($array)->make();
                                              \Psalm\Testing\assertType('User', $_array);;

/** @var int|null $maybeInt */
$maybeInt = null;
$_maybeInt = User::factory($maybeInt)->make();
                                                                       \Psalm\Testing\assertType('User|Collection<int, User>', $_maybeInt);;

/** @var string $string */
$string = '';
/** @psalm-suppress ArgumentTypeCoercion */
$_string = User::factory($string)->make();
                                                                     \Psalm\Testing\assertType('User|Collection<int, User>', $_string);;

/** @var list<int|null> $unpacked */
$unpacked = [3];
/** @psalm-suppress InvalidArgument */
$_unpack = User::factory(...$unpacked)->make();
                                                                     \Psalm\Testing\assertType('User|Collection<int, User>', $_unpack);;

// ----- Constructor and new() -----
$_newThree = (new UserFactory(3))->make();
                                                                  \Psalm\Testing\assertType('Collection<int, User>', $_newThree);;

$_newNamed = (new UserFactory(count: 2))->make();
                                                                  \Psalm\Testing\assertType('Collection<int, User>', $_newNamed);;

$_newOne = (new UserFactory(1))->make();
                                                                \Psalm\Testing\assertType('Collection<int, User>', $_newOne);;

$_newBare = (new UserFactory())->make();
                                                \Psalm\Testing\assertType('User', $_newBare);;

$_newNull = (new UserFactory(null))->make();
                                                \Psalm\Testing\assertType('User', $_newNull);;

$_staticNew = UserFactory::new()->make();
                                                  \Psalm\Testing\assertType('User', $_staticNew);;

$_staticNewState = UserFactory::new(['admin' => true])->make();
                                                       \Psalm\Testing\assertType('User', $_staticNewState);;

// ----- Custom methods stay callable after the count is set -----
$_adminStatic = User::factory(3)->admin()->create();
                                                                     \Psalm\Testing\assertType('Collection<int, User>', $_adminStatic);;

$_adminThis = User::factory(3)->thisAdmin()->create();
                                                                   \Psalm\Testing\assertType('Collection<int, User>', $_adminThis);;

$_adminNative = User::factory(3)->nativeStatic()->create();
                                                                     \Psalm\Testing\assertType('Collection<int, User>', $_adminNative);;

$_adminSingle = User::factory()->admin()->create();
                                                    \Psalm\Testing\assertType('User', $_adminSingle);;

$_countThenAdmin = User::factory()->count(3)->admin()->create();
                                                                        \Psalm\Testing\assertType('Collection<int, User>', $_countThenAdmin);;

$_timesThenAdmin = UserFactory::times(3)->admin()->make();
                                                                        \Psalm\Testing\assertType('Collection<int, User>', $_timesThenAdmin);;

$_countNullSingle = User::factory(3)->count(null)->make();
                                                        \Psalm\Testing\assertType('User', $_countNullSingle);;

$_sequence = User::factory()->forEachSequence(['a' => 1], ['a' => 2])->admin()->make();
                                                                  \Psalm\Testing\assertType('Collection<int, User>', $_sequence);;

$held = User::factory(3);
$_held = $held->create();
                                                              \Psalm\Testing\assertType('Collection<int, User>', $_held);;

// ----- Subclass of a concrete factory, and a generic abstract intermediate -----
$_adminSub = (new AdminUserFactory(3))->superAdmin()->admin()->create();
                                                                  \Psalm\Testing\assertType('Collection<int, User>', $_adminSub);;

$_adminSubCount = AdminUserFactory::new()->count(3)->superAdmin()->admin()->make();
                                                                       \Psalm\Testing\assertType('Collection<int, User>', $_adminSubCount);;

$_generic = (new ThingFactory(3))->special()->common()->create();
                                                                  \Psalm\Testing\assertType('Collection<int, Thing>', $_generic);;

// ----- Explicit `@use HasFactory<OrderFactory>` -----
$_orderMany = Order::factory(3)->paid()->create();
                                                                    \Psalm\Testing\assertType('Collection<int, Order>', $_orderMany);;

$_orderOne = Order::factory()->paid()->create();
                                                  \Psalm\Testing\assertType('Order', $_orderOne);;

// ----- Native `: self` drops the count: the union is the sound answer -----
$_nativeSelf = User::factory(3)->nativeSelf()->create();
                                                                         \Psalm\Testing\assertType('User|Collection<int, User>', $_nativeSelf);;
?>
