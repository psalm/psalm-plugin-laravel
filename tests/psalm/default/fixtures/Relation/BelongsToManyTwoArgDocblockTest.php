<?php declare(strict_types=1);

use App\Models\Part;
use App\Models\Shop;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * `BelongsToMany` / `MorphToMany` declare `TPivotModel` and `TAccessor` with defaults, so a docblock that
 * names only `<TRelatedModel, TDeclaringModel>` is complete: no MissingTemplateParam, and the trailing slots
 * fill from the defaults (`Pivot` / `MorphPivot`, `'pivot'`). `HasRelationships::belongsToMany()` therefore
 * returns the 2-arg form.
 */
final class TwoArgPivotOwner extends Model
{
    /** @psalm-return BelongsToMany<Part, $this> */
    public function viaThis(): BelongsToMany
    {
        return $this->belongsToMany(Part::class);
    }

    /** @psalm-return BelongsToMany<Part, self> */
    public function viaSelf(): BelongsToMany
    {
        $_inBody = $this->belongsToMany(Part::class);
                                                                                                                                                \Psalm\Testing\assertType('BelongsToMany<Part, TwoArgPivotOwner, \\Illuminate\\Database\\Eloquent\\Relations\\Pivot, \'pivot\'>', $_inBody);

        return $_inBody;
    }

    /** @psalm-return MorphToMany<WorkOrder, $this> */
    public function morphed(): MorphToMany
    {
        return $this->morphToMany(WorkOrder::class, 'workable');
    }

    /** The stub's 2-arg `morphToMany()` / `morphedByMany()` returns fill `MorphPivot`, not `Pivot`. */
    public function morphPivotsFromTheStubDefaults(): void
    {
        $_toMany = $this->morphToMany(WorkOrder::class, 'workable')->first()?->pivot;
                                                                                                         

        $_byMany = $this->morphedByMany(WorkOrder::class, 'workable')->first()?->pivot; \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\MorphPivot|null', $_toMany);
                                                                                                          \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\MorphPivot|null', $_byMany);
    }
}

function two_arg_docblock_call_site(TwoArgPivotOwner $owner): void
{
    $_relation = $owner->viaThis();
                                                                                                                                             

    $_pivot = $owner->viaThis()->first()?->pivot; \Psalm\Testing\assertType('BelongsToMany<Part, TwoArgPivotOwner, \\Illuminate\\Database\\Eloquent\\Relations\\Pivot, \'pivot\'>', $_relation);
                                                                                                \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\Pivot|null', $_pivot);
}

/** @param BelongsToMany<Part, Shop> $relation */
function two_arg_docblock_param(BelongsToMany $relation): void
{
    $_first = $relation->first();
                                                                                                                     

    $_pivot = $_first?->pivot; \Psalm\Testing\assertType('(Part&object{pivot: \\Illuminate\\Database\\Eloquent\\Relations\\Pivot})|null', $_first);
                                                                                               

    $_chained = $relation->wherePivot('quantity', 1)->first()?->pivot; \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\Pivot|null', $_pivot);
                                                                                                  \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\Pivot|null', $_chained);
}

/** @param MorphToMany<WorkOrder, Shop> $relation */
function two_arg_docblock_morph_param(MorphToMany $relation): void
{
    $_pivot = $relation->first()?->pivot;
                                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Relations\\MorphPivot|null', $_pivot);
}

// Negative control: `TDeclaringModel` has no default, so a 1-arg docblock is still incomplete.
/** @param BelongsToMany<Part> $relation */ // error: MissingTemplateParam "Illuminate\Database\Eloquent\Relations\BelongsToMany has missing template params, expecting at least 2"
function one_arg_docblock_param(BelongsToMany $relation): int
{
    return $relation->count();
}
?>
