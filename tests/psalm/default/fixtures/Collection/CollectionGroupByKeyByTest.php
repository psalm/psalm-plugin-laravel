<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use App\Collections\AmbiguousCollectionGroupingCollection;
use App\Collections\CollectionGroupingCollection;
use App\Models\CollectionGroupingModel;
use App\Models\Customer;

/** @param Collection<string, CollectionGroupingModel> $items */
function group_by_on_support_collection(Collection $items): void
{
    $_default = $items->groupBy('foreign_id');
                                                                                                        

    $_preserved = $items->groupBy('foreign_id', true); \Psalm\Testing\assertType('Collection<int, Collection<int, CollectionGroupingModel>>', $_default);
                                                                                                             

    $_false = $items->groupBy('foreign_id', false); \Psalm\Testing\assertType('Collection<int, Collection<string, CollectionGroupingModel>>', $_preserved);
                                                                                                      

    $preserveKeys = \rand(0, 1) === 1; \Psalm\Testing\assertType('Collection<int, Collection<int, CollectionGroupingModel>>', $_false);
    $_dynamic = $items->groupBy('foreign_id', $preserveKeys);
                                                                                                               

    $_bool = $items->groupBy('active'); \Psalm\Testing\assertType('Collection<int, Collection<int|string, CollectionGroupingModel>>', $_dynamic);
                                                                                                     

    $_enum = $items->groupBy('kind'); \Psalm\Testing\assertType('Collection<int, Collection<int, CollectionGroupingModel>>', $_bool);
                                                                                                      \Psalm\Testing\assertType('Collection<int, Collection<int, CollectionGroupingModel>>', $_enum);
}

/** @param EloquentCollection<int, CollectionGroupingModel> $items */
function key_by_on_eloquent_collection(EloquentCollection $items): void
{
    $_int = $items->keyBy('foreign_id');
                                                                                           

    $_bool = $items->keyBy('active'); \Psalm\Testing\assertType('EloquentCollection<int, CollectionGroupingModel>', $_int);
                                                                                            

    // Laravel resolves an enum key through enum_value(), so an int-backed column narrows like groupBy().
    $_enum = $items->keyBy('kind'); \Psalm\Testing\assertType('EloquentCollection<int, CollectionGroupingModel>', $_bool);
                                                                                            

    // A string-backed enum would key by string, which the handler does not model, so it declines.
    $_stringEnum = $items->keyBy('label'); \Psalm\Testing\assertType('EloquentCollection<int, CollectionGroupingModel>', $_enum);
                                                                                                         \Psalm\Testing\assertType('EloquentCollection<array-key, CollectionGroupingModel>', $_stringEnum);
}

function group_by_on_eloquent_collection(): void
{
    $_result = CollectionGroupingModel::all()->groupBy('foreign_id');
                                                                                                                       

    // EloquentCollection constrains TValue to Model even though groupBy() necessarily
    // nests collections. The one InvalidTemplateParam below is Laravel's known contract
    // conflict (#1229); this chained shape guards against accidentally emitting it twice.
    CollectionGroupingModel::with([])->get()->groupBy('foreign_id')->each( // error: InvalidTemplateParam "Extended template param TModel of Illuminate\Database\Eloquent\Collection<int, Illuminate\Database\Eloquent\Collection<int, App\Models\CollectionGroupingModel>> expects type Illuminate\Database\Eloquent\Model, type Illuminate\Database\Eloquent\Collection<int, App\Models\CollectionGroupingModel> given"
        static function ($_group, $_foreignId): void {
                                                                                                      \Psalm\Testing\assertType('EloquentCollection<int, CollectionGroupingModel>', $_group);
                                                             \Psalm\Testing\assertType('int', $_foreignId);
        },
    ); \Psalm\Testing\assertType('EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>', $_result);
}

function key_by_on_custom_collection(CollectionGroupingCollection $items): void
{
    $_result = $items->keyBy('foreign_id');
                                                                                                         \Psalm\Testing\assertType('CollectionGroupingCollection<int, CollectionGroupingModel>', $_result);
}

/** @param Collection<int, CollectionGroupingModel|Customer> $items */
function union_models_and_nullable_columns_defer(Collection $items): void
{
    $_union = $items->groupBy('foreign_id');
                                                                                                                     

    $_nullable = $items->keyBy('nullable_id'); \Psalm\Testing\assertType('Collection<array-key, Collection<int, CollectionGroupingModel|Customer>>', $_union);
                                                                                                        \Psalm\Testing\assertType('Collection<array-key, CollectionGroupingModel|Customer>', $_nullable);

}

/** An ambiguous model binding must defer instead of narrowing pluck() from the first model. */
function ambiguous_custom_collection_pluck_defers(AmbiguousCollectionGroupingCollection $items): void
{
    $_result = $items->pluck('foreign_id');
                                                                           \Psalm\Testing\assertType('Collection<array-key, mixed>', $_result);
}
?>
