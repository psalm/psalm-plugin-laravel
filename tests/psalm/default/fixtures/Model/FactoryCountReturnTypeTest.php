<?php declare(strict_types=1);

namespace App\Sandbox;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use function Psalm\Testing\assertType;

/**
 * @extends Factory<Customer>
 */
final class CustomerFactory extends Factory
{
    /** @var class-string<Customer> */
    protected $model = Customer::class;

    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}


// ----- Default factory call (no count) ---------------------------------------
// `new CustomerFactory()` infers `TCount = null` from the omitted constructor argument, so `create()`
// is the single-model branch. A factory that only arrives as a parameter keeps the `int|null`
// default and both branches: see FactoryBoundCountDefaultTest.php.
$_default = (new CustomerFactory())->create();
assertType('\\App\\Models\\Customer', $_default); ;

// ----- count(N>1) ------------------------------------------------------------
$_count3 = (new CustomerFactory())->count(3)->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_count3); ;

// ----- count(1) — Laravel returns a one-item Collection ---------------------
$_count1 = (new CustomerFactory())->count(1)->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_count1); ;

// ----- count(0) — Laravel returns an empty Collection -----------------------
$_count0 = (new CustomerFactory())->count(0)->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_count0); ;

// ----- count(null) — explicit single mode -----------------------------------
$_countNull = (new CustomerFactory())->count(null)->create();
assertType('\\App\\Models\\Customer', $_countNull); ;

// ----- times(N) static call -------------------------------------------------
$_times3 = CustomerFactory::times(3)->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_times3); ;

// ----- count(N>1)->make() ---------------------------------------------------
$_makeCount3 = (new CustomerFactory())->count(3)->make();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_makeCount3); ;

// ----- count(N>1)->createQuietly() ------------------------------------------
$_quietCount3 = (new CustomerFactory())->count(3)->createQuietly();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_quietCount3); ;

// ----- count(N>1)->lazy() — Closure of the conditional ----------------------
$_lazyCount3 = (new CustomerFactory())->count(3)->lazy();
assertType('Closure():\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_lazyCount3); ;

// ----- createOne always single, regardless of count -------------------------
$_createOne = (new CustomerFactory())->count(3)->createOne();
assertType('\\App\\Models\\Customer', $_createOne); ;

// ----- makeOne always single ------------------------------------------------
$_makeOne = (new CustomerFactory())->count(3)->makeOne();
assertType('\\App\\Models\\Customer', $_makeOne); ;

// ----- createMany always Collection -----------------------------------------
$_createMany = (new CustomerFactory())->createMany();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_createMany); ;

// ----- makeMany always Collection -------------------------------------------
$_makeMany = (new CustomerFactory())->makeMany();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_makeMany); ;

// ----- count then state preserves plurality through `static` return ---------
$_countThenState = (new CustomerFactory())->count(3)->state(['email' => 'a@b'])->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_countThenState); ;

// ----- non-null int variable: definitely a Collection -----------------------
$n = random_int(2, 5);
$_variableInt = (new CustomerFactory())->count($n)->create();
assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_variableInt); ;

// ----- nullable int variable: union is the contract -------------------------
/** @var int|null */
$maybeNull = null;
$_variableNullable = (new CustomerFactory())->count($maybeNull)->create();
assertType('\\App\\Models\\Customer|\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $_variableNullable); ;

?>
