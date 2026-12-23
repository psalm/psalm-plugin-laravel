<?php declare(strict_types=1);

use App\Builders\MechanicBuilder;
use App\Builders\VehicleBuilder;
use App\Builders\WorkOrderBuilder;
use App\Models\AbstractDocument;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomRelationOwner;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * How the callback's relation is resolved: its CLASS (is it a MorphTo?) is read separately from its
 * related-model inference, and the related model comes from RelationResolver, as the relation-name rule
 * does, so every shape that resolver understands types `$q`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1676
 */

/** A relation whose generic is declared but whose body the parser cannot read (`$r = ...; return $r;`). */
class LocalOwner extends Customer
{
    /** @return HasMany<Vehicle, Customer> */
    public function localVehicles(): HasMany
    {
        $relation = $this->hasMany(Vehicle::class);

        return $relation;
    }
}

/** The parser pins `static::class` to the declaring class; a delegating relation inherits that pin. */
class PeerBase extends \Illuminate\Database\Eloquent\Model
{
    public function peers(): HasMany
    {
        return $this->peerHelper();
    }

    protected function peerHelper(): HasMany
    {
        return $this->hasMany(static::class);
    }
}

final class PeerChild extends PeerBase
{
    /** A child-declared wrapper around the inherited, delegating relation. */
    public function wrappedPeers(): HasMany
    {
        return $this->peers();
    }
}

/** A body the parser cannot read, declared as two alternatives that target different models. */
class AmbiguousOwner extends Customer
{
    /** @return HasMany<Vehicle, Customer>|HasOne<WorkOrder, Customer> */
    public function either(): HasMany|HasOne
    {
        $relation = $this->hasMany(Vehicle::class);

        return $relation;
    }
}

/** A MorphTo with no generic annotation (`Shop::shopable(): MorphTo`) is still a direct MorphTo. */
function test_unannotated_morph_to_takes_the_literal_types(): void
{
    Shop::query()->whereHasMorph('shopable', [Vehicle::class, WorkOrder::class], function ($q, $type): void {
                                                                                               
                                                                                            
        $q->where('type', $type); \Psalm\Testing\assertType('VehicleBuilder<Vehicle>|WorkOrderBuilder<WorkOrder>', $q); \Psalm\Testing\assertType('class-string<Vehicle>|class-string<WorkOrder>', $type);
    });
}

/** A trait-hosted relation resolves against the composing model, not the trait. */
function test_trait_hosted_relation(): void
{
    WorkOrder::query()->whereHas('revisions', function ($q): void {
                                                                       
        $q->whereCompleted(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $q);
    });
    WorkOrder::query()->whereHas('revisionAuthor', function ($q): void {
                                                                     
        $q->where('id', 1); \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $q);
    });
    WorkOrder::query()->whereHas('revisions.revisions', function ($q): void {
                                                                       
        $q->whereCompleted(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $q);
    });
    WorkOrder::query()->withWhereHas('revisions', function ($q): void {
                                                                                                     
        $q->where('id', 1); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>|HasMany<WorkOrder, WorkOrder>', $q);
    });
}

/**
 * A trait composed by a PARENT binds `self` to that parent. On a subclass receiver that related model (an
 * ancestor of the receiver) is indistinguishable from a `static::class` leak, so it declines.
 */
function test_trait_on_parent_model_declines(): void
{
    Contract::query()->whereHas('revisions', function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('mixed', $q); // error: MixedMethodCall "Cannot determine the type of $q when calling method where"
    });
    Contract::query()->withWhereHas('revisions', function ($q): void {
                                                                                                                                                                               
        $q->where('id', 1); \Psalm\Testing\assertType('Builder<Illuminate\\Database\\Eloquent\\Model>|Relation<Illuminate\\Database\\Eloquent\\Model, Illuminate\\Database\\Eloquent\\Model, mixed>', $q);
    });
}

/**
 * `documentParts()` is a bare native `HasMany` declared on the abstract parent: the body names the related
 * model, and the receiver's own class is the Relation's parent model.
 */
function test_native_only_relation_inherited_from_parent(): void
{
    Contract::query()->whereHas('documentParts', function ($q): void {
                                                         
        $q->where('id', 1); \Psalm\Testing\assertType('Builder<Part>', $q);
    });
    Contract::query()->withWhereHas('documentParts', function ($q): void {
                                                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('Builder<Part>|HasMany<Part, Contract>', $q);
    });
}

/** Two declared alternatives name no single related model or relation class: the first must not win. */
function test_declared_union_of_relations_declines(): void
{
    AmbiguousOwner::query()->whereHas('either', function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('mixed', $q); // error: MixedMethodCall "Cannot determine the type of $q when calling method where"
    });
}

/** A related model that is an ancestor of a subclass receiver may be a `static::class` leak, however it is reached. */
function test_ancestor_related_model_declines_on_delegation(): void
{
    PeerChild::query()->whereHas('peers', function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('mixed', $q); // error: MixedMethodCall "Cannot determine the type of $q when calling method where"
    });
    PeerChild::query()->whereHas('wrappedPeers', function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('mixed', $q); // error: MixedMethodCall "Cannot determine the type of $q when calling method where"
    });
}

/** Two composed traits declare `revisions()`: the one `insteadof` picks (HasArchivedRevisions, a DamageReport relation) types the callback. */
function test_insteadof_trait_relation_resolves_the_picked_body(): void
{
    Supplier::query()->whereHas('revisions', function ($q): void {
                                                                                                         
        $q->where('id', 1); \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Builder<App\\Models\\DamageReport>', $q);
    });
}

/** A relation declared on a PARENT model binds the subclass receiver as the Relation's parent model. */
function test_relation_inherited_from_parent_model(): void
{
    LocalOwner::query()->withWhereHas('vehicles', function ($q): void {
                                                                                                
        $q->where('year', 2020); \Psalm\Testing\assertType('VehicleBuilder<Vehicle>|HasMany<Vehicle, LocalOwner>', $q);
    });
}

/** A declared generic is enough for the related model, even when the body is not a plain factory call. */
function test_declared_generic_relation(): void
{
    LocalOwner::query()->whereHas('localVehicles', function ($q): void {
                                                                   
        $q->whereElectric(); \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $q);
    });
    LocalOwner::query()->whereHas('localVehicles.workOrders', function ($q): void {
                                                                       
        $q->whereCompleted(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $q);
    });
}

/** The eager-load slot needs the Relation type itself, which the unparseable body cannot give: it declines. */
function test_eager_load_without_a_parsed_relation_type_declines(): void
{
    LocalOwner::query()->withWhereHas('localVehicles', function ($q): void {
                                                                                                                                                                               
        $q->whereElectric(); \Psalm\Testing\assertType('Builder<Illuminate\\Database\\Eloquent\\Model>|Relation<Illuminate\\Database\\Eloquent\\Model, Illuminate\\Database\\Eloquent\\Model, mixed>', $q);
    });
}

/** SwappedHasMany declares the owner first, so slot zero is not the related model. */
function test_custom_relation_with_reordered_templates_declines(): void
{
    CustomRelationOwner::query()->whereHas('swapped', function ($q): void { // error: MissingClosureParamType "Parameter $q has no provided type"
                                                 
        $q->where('id', 1); \Psalm\Testing\assertType('mixed', $q); // error: MixedMethodCall "Cannot determine the type of $q when calling method where"
    });
}
?>
