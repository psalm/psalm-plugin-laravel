<?php declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;
use App\Models\Part;
use App\Models\WorkOrder;

/**
 * getCollection() narrows to Eloquent\Collection when TValue is a Model: paginate()/
 * simplePaginate()/cursorPaginate() on an Eloquent\Builder always hold an Eloquent
 * collection at runtime, so the conditional return proves the Eloquent-only surface
 * (e.g. load()) is safe to call without a manual cast.
 *
 * Customer has no custom collection, so this also pins the CustomCollectionHandler
 * decline path: the base Eloquent\Collection type must survive untouched.
 */
function eloquent_paginate_get_collection_is_eloquent(): void
{
    $_length = Customer::query()->paginate()->getCollection();
                                                                                                    
    $_length->load('primaryVehicle'); \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Collection<int, Customer>', $_length);

    $_simple = Customer::query()->simplePaginate()->getCollection();
                                                                                                    

    $_cursor = Customer::query()->cursorPaginate()->getCollection(); \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Collection<int, Customer>', $_simple);
                                                                                                     \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Collection<int, Customer>', $_cursor);
}

/**
 * WorkOrder declares a custom collection via #[CollectedBy(WorkOrderCollection::class)].
 * getCollection() on all three pagination styles should narrow to the custom collection,
 * and the narrowed type must expose WorkOrderCollection-only methods.
 */
function collected_by_paginate_get_collection_is_custom_collection(): void
{
    $_length = WorkOrder::query()->paginate()->getCollection();
                                                                                                 
    $_length->completed(); \Psalm\Testing\assertType('App\\Collections\\WorkOrderCollection<int, WorkOrder>', $_length);
    $_length->totalLaborHours();

    $_simple = WorkOrder::query()->simplePaginate()->getCollection();
                                                                                                 

    $_cursor = WorkOrder::query()->cursorPaginate()->getCollection(); \Psalm\Testing\assertType('App\\Collections\\WorkOrderCollection<int, WorkOrder>', $_simple);
                                                                                                  \Psalm\Testing\assertType('App\\Collections\\WorkOrderCollection<int, WorkOrder>', $_cursor);
}

/**
 * Part declares a custom collection via a newCollection() override (the second detection
 * pattern, distinct from #[CollectedBy]) — getCollection() should narrow the same way.
 */
function new_collection_override_paginate_get_collection_is_custom_collection(): void
{
    $_length = Part::query()->paginate()->getCollection();
                                                                                        \Psalm\Testing\assertType('App\\Collections\\PartCollection<int, Part>', $_length);
}

/**
 * Query\Builder rows hydrate as stdClass (not a Model), so getCollection() stays on the
 * Support\Collection fallback branch.
 */
function query_builder_paginate_get_collection_stays_support(): void
{
    $_collection = DB::table('users')->paginate()->getCollection();
                                                                                                \Psalm\Testing\assertType('Illuminate\\Support\\Collection<int, \\stdClass>', $_collection);
}

/** An array-valued TValue also stays on the Support\Collection fallback branch. */
function array_value_paginator_get_collection_stays_support(): void
{
    /** @var LengthAwarePaginator<int, array{id: int}> $paginator */
    $paginator = Customer::query()->paginate();

    $_collection = $paginator->getCollection();
                                                                                                     \Psalm\Testing\assertType('Illuminate\\Support\\Collection<int, array{id: int}>', $_collection);
}

/**
 * WorkOrder and Part declare DIFFERENT custom collections (WorkOrderCollection,
 * PartCollection) — a paginator whose TValue unions both is ambiguous, which
 * `hasMultipleModelTypes()` must catch. This pins that decline branch: without it,
 * `paginatorCollectionType()` would deterministically pick just one of the two model
 * classes out of the union and narrow to its collection, silently discarding the other.
 */
function union_of_models_with_different_custom_collections_stays_base_eloquent(): void
{
    /** @var LengthAwarePaginator<int, WorkOrder|Part> $paginator */
    $paginator = WorkOrder::query()->paginate();

    $_collection = $paginator->getCollection();
                                                                                                               \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Collection<int, WorkOrder|Part>', $_collection);
}

/**
 * On the ANSWER path (a registered custom collection is found), the receiver's own TKey
 * must survive, not get rebuilt as a hardcoded `int`. setCollection() re-templates $this
 * via @psalm-this-out from the passed Collection's own inferred key/value, so a non-int
 * key here (`collect(['a' => ...])`) is a real, reachable receiver template — the same
 * class of bug as `WorkOrder|null` losing the `null` or `WorkOrder&Arrayable` losing the
 * intersection.
 */
function custom_collection_answer_preserves_non_int_receiver_key(): void
{
    $paginator = WorkOrder::query()->paginate();
    $paginator->setCollection(collect(['a' => new WorkOrder()]));

    $_collection = $paginator->getCollection();
                                                                                                      \Psalm\Testing\assertType('App\\Collections\\WorkOrderCollection<\'a\', WorkOrder>', $_collection);
}
?>
