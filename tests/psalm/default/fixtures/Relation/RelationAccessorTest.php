<?php declare(strict_types=1);

use App\Collections\PartCollection;
use App\Collections\WorkOrderCollection;
use App\Models\Customer;
use App\Models\DamageReport;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/497
 *
 * Test that relationship methods WITHOUT generic type annotations are
 * resolved as magic property accessors with correct types.
 */

// --- Single relations: ?RelatedModel ---

function test_belongsTo_without_generics(Shop $shop): ?Customer
{
                                                         
    $owner = $shop->owner; \Psalm\Testing\assertType('Customer|null', $owner);
    return $owner;
}

function test_hasOne_without_generics(Shop $shop): ?Invoice
{
                                                          
    $invoice = $shop->latestInvoice; \Psalm\Testing\assertType('Invoice|null', $invoice);
    return $invoice;
}

function test_morphOne_without_generics(Shop $shop): ?DamageReport
{
                                                              
    $report = $shop->latestReport; \Psalm\Testing\assertType('DamageReport|null', $report);
    return $report;
}

function test_belongsTo_chained_withDefault(Shop $shop): ?Customer
{
                                                            
    $customer = $shop->defaultCustomer; \Psalm\Testing\assertType('Customer|null', $customer);
    return $customer;
}

// --- Collection relations: custom collection types when registered (#645) ---

/** @return WorkOrderCollection<int, WorkOrder> */
function test_hasMany_custom_collection(Shop $shop): WorkOrderCollection
{
                                                                                    
    $workOrders = $shop->workOrders; \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $workOrders);
    return $workOrders;
}

/** @return PartCollection<int, Part> */
function test_belongsToMany_custom_collection(Shop $shop): PartCollection
{
                                                                     
    $parts = $shop->parts; \Psalm\Testing\assertType('PartCollection<int, Part>', $parts);
    return $parts;
}

// Supplier has no custom collection — still returns default Collection
/** @return Collection<int, Supplier> */
function test_morphMany_without_generics(Shop $shop): Collection
{
                                                                         
    $suppliers = $shop->suppliers; \Psalm\Testing\assertType('Collection<int, Supplier>', $suppliers);
    return $suppliers;
}

// Mechanic has no custom collection — still returns default Collection
/** @return Collection<int, Mechanic> */
function test_hasManyThrough_without_generics(Shop $shop): Collection
{
                                                                         
    $mechanics = $shop->mechanics; \Psalm\Testing\assertType('Collection<int, Mechanic>', $mechanics);
    return $mechanics;
}

/** @return WorkOrderCollection<int, WorkOrder> */
function test_morphToMany_custom_collection(Shop $shop): WorkOrderCollection
{
                                                                                       
    $allWorkOrders = $shop->allWorkOrders; \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $allWorkOrders);
    return $allWorkOrders;
}

function test_hasOneThrough_without_generics(Shop $shop): ?Customer
{
                                                                
    $vehicleOwner = $shop->vehicleOwner; \Psalm\Testing\assertType('Customer|null', $vehicleOwner);
    return $vehicleOwner;
}

/** @return WorkOrderCollection<int, WorkOrder> */
function test_morphedByMany_custom_collection(Shop $shop): WorkOrderCollection
{
                                                                                    
    $workOrders = $shop->morphedWorkOrders; \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $workOrders);
    return $workOrders;
}

// --- MorphTo: ?Model (polymorphic, can't determine specific type) ---

function test_morphTo_without_generics(Shop $shop): ?Model
{
                                                         
    $shopable = $shop->shopable; \Psalm\Testing\assertType('Model|null', $shopable);
    return $shopable;
}

function test_morphTo_with_psalm_return_generics(Invoice $invoice): Customer|Supplier|null
{
                                                                     
    $billable = $invoice->billable; \Psalm\Testing\assertType('Customer|Supplier|null', $billable);
    return $billable;
}

function test_morphTo_with_return_generics(Part $part): Supplier|WorkOrder|null
{
                                                                       
    $orderedBy = $part->orderedBy; \Psalm\Testing\assertType('Supplier|WorkOrder|null', $orderedBy);
    return $orderedBy;
}

function test_morphTo_with_phpstan_return_generics(DamageReport $report): Vehicle|WorkOrder|null
{
                                                                       
    $reportable = $report->reportable; \Psalm\Testing\assertType('Vehicle|WorkOrder|null', $reportable);
    return $reportable;
}

// --- No declared return type: inferred from method body ---

function test_no_return_type_morphOne(Customer $customer): ?DamageReport
{
                                                              
    $report = $customer->latestReport; \Psalm\Testing\assertType('DamageReport|null', $report);
    return $report;
}

// Supplier has no custom collection — default Collection
/** @return Collection<int, Supplier> */
function test_no_return_type_morphMany(Shop $shop): Collection
{
                                                                         
    $suppliers = $shop->supplierList; \Psalm\Testing\assertType('Collection<int, Supplier>', $suppliers);
    return $suppliers;
}

// --- Existing behavior: generics still work ---

function test_belongsTo_with_generics(Invoice $invoice): ?WorkOrder
{
                                                              
    $workOrder = $invoice->workOrder; \Psalm\Testing\assertType('WorkOrder|null', $workOrder);
    return $workOrder;
}

/** @return Collection<int, Vehicle> */
function test_hasMany_with_generics(Customer $customer): Collection
{
                                                                       
    $vehicles = $customer->vehicles; \Psalm\Testing\assertType('Collection<int, Vehicle>', $vehicles);
    return $vehicles;
}

// --- Generics + custom collection: WorkOrder has #[CollectedBy(WorkOrderCollection)] ---

/** @return WorkOrderCollection<int, WorkOrder> */
function test_morphToMany_with_generics_custom_collection(\App\Models\Admin $admin): WorkOrderCollection
{
                                                                                    
    $workOrders = $admin->workOrders; \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $workOrders);
    return $workOrders;
}
?>
