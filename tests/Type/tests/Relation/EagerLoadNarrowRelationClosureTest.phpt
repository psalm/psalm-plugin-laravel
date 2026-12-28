--FILE--
<?php declare(strict_types=1);

use App\Models\DamageReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/*
 * Where RelationCallbackParamsHandler declines, a constraint closure may still name the relation class it receives.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2696
 */

/** The example of the Laravel docs: the handler never types a MorphTo. */
function test_morph_to(DamageReport $report): void
{
    DamageReport::with(['reportable' => function (MorphTo $morphTo): void {
        $morphTo->morphWithCount([]);
    }]);
    $report->load(['reportable' => function (MorphTo $morphTo): void {
        $morphTo->morphWithCount([]);
    }]);
    $report->loadMissing(['reportable' => function (MorphTo $morphTo): void {
        $morphTo->morphWithCount([]);
    }]);
}

/** @param Collection<int, Model> $models */
function test_model_typed_receivers(Model $model, Collection $models): void
{
    $model->load(['workOrders' => function (HasMany $query): void {
        $query->limit(1);
    }]);
    $models->load(['workOrders' => function (HasMany $query): void {
        $query->limit(1);
    }]);
    $models->loadMissing(['workOrders' => function (HasMany $query): void {
        $query->limit(1);
    }]);
}

/** A dot path through a MorphTo is declined too, and `withOnly()` shares the element type. */
function test_declined_path_and_with_only(): void
{
    DamageReport::with(['reportable.workOrders' => function (HasMany|Builder $query): void {
        $query->limit(1);
    }]);
    DamageReport::query()->withOnly(['reportable' => function (MorphTo $morphTo): void {
        $morphTo->morphWithCount([]);
    }]);
}

/** @param Builder<Model> $builder */
function test_untyped_param_is_still_a_relation(Model $model, Builder $builder): void
{
    $model->load(['workOrders' => function ($query): void {
        /** @psalm-check-type-exact $query = \Illuminate\Database\Eloquent\Relations\Relation<Model, Model, mixed> */
        echo $query::class;
    }]);
    $builder->withOnly(['workOrders' => function ($query): void {
        /** @psalm-check-type-exact $query = \Illuminate\Database\Eloquent\Relations\Relation<Model, Model, mixed> */
        echo $query::class;
    }]);
}
?>
--EXPECTF--
