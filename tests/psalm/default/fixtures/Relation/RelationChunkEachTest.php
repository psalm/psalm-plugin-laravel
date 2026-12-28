<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\SpecializationPivot;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use function Psalm\Testing\assertType;

/**
 * chunk()/chunkById()/chunkByIdDesc()/each()/eachById() on BelongsToMany hydrate the pivot
 * before calling back, so callback parameters carry the pivot intersection.
 *
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_belongsToMany_chunk_family(BelongsToMany $relation): void
{
    $relation->chunk(10, function ($rows, $page): void {
        echo $rows->count(), $page;
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, MechanicSpecialization&object{pivot: SpecializationPivot}>', $rows);
        assertType('int', $page);
    });

    $relation->chunkById(10, function ($rows): void {
        echo $rows->count();
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, MechanicSpecialization&object{pivot: SpecializationPivot}>', $rows);
    });

    $relation->chunkByIdDesc(10, function ($rows): void {
        echo $rows->count();
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, MechanicSpecialization&object{pivot: SpecializationPivot}>', $rows);
    });
}

/**
 * @param BelongsToMany<MechanicSpecialization, Mechanic, SpecializationPivot, 'pivot'> $relation
 */
function test_belongsToMany_each_family(BelongsToMany $relation): void
{
    $relation->each(function ($model, $index): void {
        echo $model::class, $index;
        assertType('MechanicSpecialization&object{pivot: SpecializationPivot}', $model);
        assertType('int', $index);
    });

    $relation->eachById(function ($model): void {
        echo $model::class;
        assertType('MechanicSpecialization&object{pivot: SpecializationPivot}', $model);
    });
}

/**
 * @param HasManyThrough<Invoice, WorkOrder, Customer> $relation
 */
function test_hasManyThrough_chunk_family(HasManyThrough $relation): void
{
    $relation->chunk(10, function ($rows, $page): void {
        echo $rows->count(), $page;
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, Invoice>', $rows);
        assertType('int', $page);
    });

    $relation->chunkById(10, function ($rows): void {
        echo $rows->count();
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, Invoice>', $rows);
    });

    $relation->chunkByIdDesc(10, function ($rows): void {
        echo $rows->count();
        assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, Invoice>', $rows);
    });
}

/**
 * @param HasManyThrough<Invoice, WorkOrder, Customer> $relation
 */
function test_hasManyThrough_each_family(HasManyThrough $relation): void
{
    $relation->each(function ($model, $index): void {
        echo $model::class, $index;
        assertType('Invoice', $model);
        assertType('int', $index);
    });

    $relation->eachById(function ($model): void {
        echo $model::class;
        assertType('Invoice', $model);
    });
}
?>
