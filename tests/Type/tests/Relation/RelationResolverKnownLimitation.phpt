--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Relations registered with `Model::resolveRelationUsing()` (relation-resolver-fixtures.php) the plugin does not
 * type although Laravel dispatches them: the accepted gaps of "`resolveRelationUsing()` relations are typed from the
 * registered closure" in docs/contributing/decisions.md. See https://github.com/psalm/psalm-plugin-laravel/issues/2498
 */
function resolver_delegation(Customer $customer): void
{
    // Calls a declared relation instead of a relation factory: only a declared closure return types it.
    $_ = $customer->delegatingVehicles;
    $_ = $customer->delegatingVehicles();
}

function resolver_named_like_builder_method(Customer $customer): void
{
    // `Model::__call()` runs the resolver before it forwards to the builder; the builder's answer stays.
    $_a = $customer->latest();
    /** @psalm-check-type-exact $_a = Builder<Customer> */

    $_b = $customer->ofName('Ada');
    /** @psalm-check-type-exact $_b = Builder<Customer> */
}

function resolver_first_class_callable(Customer $customer): void
{
    // Psalm resolves a first-class callable from declared and `@method` methods only.
    $_ = $customer->activeVehicles(...);
}
?>
--EXPECTF--
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$delegatingVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::delegatingvehicles does not exist
ImplicitQueryBuilderCall on line %d: Customer::latest() is forwarded to the query builder through Laravel's __callStatic/__call magic. Use Customer::query()->latest(...) instead.
ImplicitQueryBuilderCall on line %d: Customer::ofName() is forwarded to the query builder through Laravel's __callStatic/__call magic. Use Customer::query()->ofName(...) instead.
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::activevehicles does not exist
