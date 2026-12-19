--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\ForwardingModel;
use App\Models\KeylessPermission;
use App\Models\MagicCallModel;
use App\Models\OwnRegistryModel;
use App\Models\PseudoMethodModel;
use App\Models\RelationOverridingCustomer;
use App\Models\ResolverHostModel;
use App\Models\ScopePredicateModel;
use App\Models\Shop;
use App\Models\TraitRegistryModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Relations registered with `Model::resolveRelationUsing()` (relation-resolver-fixtures.php) that the plugin cannot
 * prove Laravel dispatches to a known relation keep what they had before the closures were read.
 * See https://github.com/psalm/psalm-plugin-laravel/issues/2498
 */
function resolver_dispatch_declines(
    Customer $customer,
    OwnRegistryModel $own,
    TraitRegistryModel $trait,
    ResolverHostModel $host,
    MagicCallModel $magic,
    RelationOverridingCustomer $overriding,
): void {
    // Laravel looks the name up with its exact case.
    $_ = $customer->ActiveVehicles();
    $_ = $customer->ActiveVehicles;

    // Registered on a subclass only.
    $_ = $customer->vipVehicles;
    $_ = $customer->vipVehicles();

    // This non-final receiver may be a subclass that registers the name again, declares a method of the name, or
    // overrides `__call()`.
    $_ = $customer->sharedVehicles;
    $_ = $customer->sharedVehicles();
    $_ = $customer->overriddenVehicles;
    $_ = $customer->overriddenVehicles();
    $_ = $overriding->overriddenVehicles;
    $_ = $host->hostVehicles;
    $_ = $host->hostVehicles();

    // A registry of its own (redeclared, or `HasRelationships` used again), a `__call()` of its own.
    $_ = $own->everyModelVehicles;
    $_ = $trait->everyModelVehicles;
    $_ = $trait->everyModelVehicles();
    $_ = $magic->hostVehicles;
    $_ = $magic->hostVehicles();

    // A static call: `__callStatic()` or the `#[Scope]` test it asks first overridden.
    $_ = ForwardingModel::forwardedVehicles();
    $_ = ScopePredicateModel::scopePredicateVehicles();

    // `getAttribute()` returns early for a falsy key.
    $_ = $customer->{'0'};
}

function resolver_closure_declines(Customer $customer, PseudoMethodModel $model): void
{
    // A parameter the receiver is not, or none declared.
    $_ = $customer->wrongParamVehicles;
    $_ = $customer->untypedVehicles;
    $_ = $customer->untypedVehicles();

    // No relation built on the closure's parameter, or the condition reassigns it.
    $_ = $customer->notARelation;
    $_ = $customer->foreignReceiver();
    $_ = $customer->swappedReceiver();

    // No related model proven.
    $_ = $customer->dynamicRelated;
    $_ = $customer->dynamicRelated();
    $_ = $customer->nativeOnlyVehicles;

    // A body that may reassign the parameter first.
    $_ = $customer->multiStatementVehicles;

    // `static` names the called class, which may not be the class the closure was written in.
    $_ = $model->staticRelated;
    $_ = $customer->declaredThisVehicles();

    // A first-class callable is no closure the plugin can read.
    $_ = $customer->callableVehicles;
}

function resolver_existing_meaning_wins(Customer $customer, Shop $shop, KeylessPermission $permission, PseudoMethodModel $model): void
{
    // A real method, an `@property`, a legacy accessor and a cast of the same name.
    $_a = $customer->latestVehicle;
    /** @psalm-check-type-exact $_a = Vehicle|null */

    $_b = $customer->latestVehicle();
    /** @psalm-check-type-exact $_b = HasOne<Vehicle, Customer> */

    $_c = $customer->primary_vehicle;
    /** @psalm-check-type-exact $_c = Vehicle|null */

    $_d = $shop->vehicle_owner_exists;
    /** @psalm-check-type-exact $_d = string */

    // No schema in this config: the cast alone types nothing, but still wins over the resolver.
    $_ = $permission->allowed;

    // A `@method`, a `@method static` and an interface's `@method`.
    $_e = $model->instancePseudo();
    /** @psalm-check-type-exact $_e = string */

    $_f = PseudoMethodModel::staticPseudo();
    /** @psalm-check-type-exact $_f = string */

    $_g = $model->contractPseudo();
    /** @psalm-check-type-exact $_g = int */
}

/** @param Factory<Customer> $factory */
function resolver_factory_declines(Factory $factory): void
{
    $_ = $factory->hasWrongParamVehicles();
    $_ = $factory->hasDynamicRelated();
    // Laravel looks up `Str::camel('ACTIVEVehicles')`, `aCTIVEVehicles`.
    $_ = $factory->hasACTIVEVehicles();
}

function resolver_walk_declines(Customer $customer): void
{
    $customer->load('overriddenVehicles.mechanic');
}

/** @param class-string<Customer> $class */
function resolver_relative_static_declines(string $class): void
{
    // A class-string, `parent::` or `self::` names a class, not the object Laravel passes to the closure.
    $_ = $class::activeVehicles();
}

final class ParentCallCustomer extends Customer
{
    public function viaParent(): void
    {
        $_ = parent::activeVehicles();
        $_ = self::activeVehicles();
    }
}

// A walk stops where the related model is not proven, and at a segment that is not the exact registry key.
Customer::with('untypedVehicles.anything');
Customer::with('dynamicRelated.anything');
Customer::with('sharedVehicles.anything');
Vehicle::with(' resolvedWorkOrders .customer');
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::activevehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$ActiveVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$vipVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::vipvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$sharedVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::sharedvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$overriddenVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::overriddenvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\ResolverHostModel::$hostVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\ResolverHostModel::hostvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\OwnRegistryModel::$everyModelVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\TraitRegistryModel::$everyModelVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\TraitRegistryModel::everymodelvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\MagicCallModel::$hostVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\MagicCallModel::hostvehicles does not exist
UndefinedMagicMethod on line %d: Magic method App\Models\ForwardingModel::forwardedvehicles does not exist
UndefinedMagicMethod on line %d: Magic method App\Models\ScopePredicateModel::scopepredicatevehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$0 is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$wrongParamVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$untypedVehicles is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::untypedvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$notARelation is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::foreignreceiver does not exist
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::swappedreceiver does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$dynamicRelated is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::dynamicrelated does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$nativeOnlyVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$multiStatementVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\PseudoMethodModel::$staticRelated is not defined
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::declaredthisvehicles does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Customer::$callableVehicles is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\KeylessPermission::$allowed is not defined
UndefinedMagicMethod on line %d: Magic method Illuminate\Database\Eloquent\Factories\Factory::haswrongparamvehicles does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Database\Eloquent\Factories\Factory::hasdynamicrelated does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Database\Eloquent\Factories\Factory::hasactivevehicles does not exist
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::activevehicles does not exist
UndefinedMagicMethod on line %d: Magic method App\Models\Customer::activevehicles does not exist
UndefinedMagicMethod on line %d: Magic method ParentCallCustomer::activevehicles does not exist
