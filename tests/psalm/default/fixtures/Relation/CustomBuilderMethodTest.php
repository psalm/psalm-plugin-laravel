<?php declare(strict_types=1);

use App\Models\Artist;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\Shop;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use function Psalm\Testing\assertType;

/**
 * Issue #1262: Relation::__call forwards custom methods to the related model's
 * effective builder and substitutes the Relation only for builder-returning branches.
 */

function test_new_eloquent_builder_fluent_method(): void {
    $_result = (new Customer())->vehicles()->whereElectric()->get();
    assertType('Collection<int, Vehicle>', $_result);
}

function test_use_eloquent_builder_attribute_fluent_method(): void {
    $_result = (new Shop())->workOrders()->whereCompleted();
    assertType('HasMany<WorkOrder, Shop>', $_result);
}

function test_static_builder_property_fluent_method(): void {
    $_result = (new Shop())->mechanics()->whereCertified();
    assertType('HasManyThrough<Mechanic, Vehicle, Shop>', $_result);
}

function test_non_templated_custom_builder_fluent_method(): void {
    // Explicitly reference the related model so psalm-tester scans and registers its
    // metadata before analyzing the relation-only call in this isolated fixture.
    static function (Invoice $_invoice): void {};
    $_result = (new Shop())->latestInvoice()->wherePaid();
    assertType('HasOne<Invoice, Shop>', $_result);
}

function test_method_inherited_from_abstract_custom_builder(): void {
    static function (Artist $_artist): void {};
    $_result = (new Shop())->artists()->accessible();

    $_nullable = (new Shop())->artists()->accessibleOrNull();
    assertType('HasMany<Artist, Shop>', $_result);
    assertType('HasMany<Artist, Shop>|null', $_nullable);
}

function test_terminal_custom_builder_returns(): void {
    $relation = (new Customer())->vehicles();

    $_count = $relation->countByMake('Toyota');

    $_first = $relation->firstByMake('Toyota');
    assertType('int<0, max>', $_count);

    $_collection = $relation->getByMake('Toyota');
    assertType('Vehicle|null', $_first);

    $_void = $relation->recordQuery(); // error: AssignmentToVoid "Cannot assign $_void to type void"
    assertType('Collection<int, Vehicle>', $_collection);
}

function test_builder_union_branch_is_decorated(): void {
    $_result = (new Customer())->vehicles()->maybeWhereElectric(true);
    assertType('HasMany<Vehicle, Customer>|null', $_result);
}

function test_declared_custom_builder_parameters(): void {
    $relation = (new Customer())->vehicles();

    $_named = $relation->whereByOptions(year: 2024, make: 'Toyota');

    $first = 'Toyota';
    assertType('HasMany<Vehicle, Customer>', $_named);
    $_variadic = $relation->whereByMakes($first, 'Honda', 'Volvo');

    $count = null;
    assertType('HasMany<Vehicle, Customer>', $_variadic);
    $_out = $relation->withMatchCount($count);
    assertType('HasMany<Vehicle, Customer>', $_out);
    assertType('int<0, max>', $count);
}

function test_method_templates_degrade_to_declared_bounds(): void {
    // Method-level templates cannot be inferred on the missing-method provider path
    // (argument types are not reliably analyzed yet at this provider's event point), so they
    // resolve to their declared upper bound.
    $_unbounded = (new Customer())->vehicles()->passthrough('Toyota');

    $_bounded = (new Customer())->vehicles()->modelPassthrough(new Vehicle());
    assertType('mixed', $_unbounded);

    $_twoArgs = (new Customer())->vehicles()->chooseModel(new Vehicle(), new Vehicle());
    assertType('Illuminate\\Database\\Eloquent\\Model', $_bounded);
    assertType('Illuminate\\Database\\Eloquent\\Model', $_twoArgs);
}

function test_custom_method_wins_over_query_builder_magic(): void {
    $_result = (new Shop())->mechanics()->groupBy('certification');
    assertType('int', $_result);
}

function test_trait_fluent_methods_are_model_aware(): void {
    $_base = (new Shop())->owner()->onlyTrashed();

    $_custom = (new Shop())->workOrders()->withTrashed();
    assertType('BelongsTo<Customer, Shop>', $_base);

    $_missing = (new Shop())->parts()->onlyTrashed();
    assertType('HasMany<WorkOrder, Shop>', $_custom);
    assertType('mixed', $_missing);
}

function test_custom_builder_params_reject_wrong_type(): void {
    (new Customer())->vehicles()->whereByMake(123); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Relations\HasMany::wherebymake expects string, but 123 provided"
}

function test_custom_builder_params_reject_wrong_arity(): void {
    (new Customer())->vehicles()->whereByMake(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Eloquent\Relations\HasMany::wherebymake - expecting make to be passed"
    (new Customer())->vehicles()->whereByMake('Toyota', 'Honda'); // error: TooManyArguments "Too many arguments for Illuminate\Database\Eloquent\Relations\HasMany::wherebymake - expecting 1 but saw 2"
}

function test_custom_builder_param_handoff_is_consumed_once(): void {
    // Custom MechanicBuilder::groupBy accepts exactly one string and populates the
    // HasManyThrough::groupby hand-off, which must be consumed by this call.
    (new Shop())->mechanics()->groupBy('certification');

    // Same relation class and method, different related model: this resolves through
    // Query\Builder's variadic groupBy and must not inherit MechanicBuilder's signature.
    (new Customer())->workOrders()->groupBy('status', 'priority');
}
?>
