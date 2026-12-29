<?php // `->pivot` on a model of a many-to-many relation, wherever the model arrives (#2727)

declare(strict_types=1);

namespace App\Sandbox\Issue2727Related;

use App\Models\Admin;
use App\Models\CustomRelationOwner;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\Part;
use App\Models\Shop;
use App\Models\SpecializationPivot;
use App\Models\Supplier;
use App\Models\Tool;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Resources\Json\JsonResource;

use function Psalm\Testing\assertType;

function relation_property(Mechanic $mechanic, Shop $shop, Admin $admin, CustomRelationOwner $owner): void
{
    // `BelongsToMany<MechanicSpecialization, $this>`
    foreach ($mechanic->specializations as $specialization) {
        echo $specialization->pivot::class;
    }

    // `BelongsToMany<MechanicSpecialization, $this, SpecializationPivot, 'pivot'>`
    foreach ($mechanic->specializationsWithPivot as $specialization) {
        echo $specialization->pivot::class;
    }

    // `BelongsToMany` without type arguments
    foreach ($shop->parts as $part) {
        echo $part->pivot::class;
    }

    // `MorphToMany<Customer>`
    foreach ($admin->customers as $customer) {
        echo $customer->pivot::class;
    }

    // `BelongsToMany<Artist, $this>` in a trait, on a body that does not name the model
    foreach ($owner->artists as $artist) {
        echo $artist->pivot::class;
    }
}

/** `tools()` declares no type, so only its body tells the relation. */
function untyped_relation(CustomRelationOwner $owner): ?Tool
{
    foreach ($owner->tools as $tool) {
        echo $tool->pivot::class;

        return $tool;
    }

    return null;
}

/** No type says which relation loaded the model, or that one did, so every guard stays meaningful. */
function parameter(Part $part): bool
{
    assertType('mixed', $part->pivot);
    $_guards = [
        $part->pivot ? 1 : 0,
        isset($part->pivot),
        ($part->pivot ?? null) === null,
        $part->pivot?->quantity, // error: MixedPropertyFetch
        $part->pivot->quantity ?? 0, // error: MixedPropertyFetch
    ];

    return $part->pivot !== null;
}

/** @mixin WorkOrder */
final class WorkOrderResource extends JsonResource
{
    public function isLinked(): bool
    {
        return $this->pivot !== null;
    }
}

/** A result of the relation method keeps its exact pivot, and the optional one stays optional. */
function relation_method(Mechanic $mechanic): void
{
    assertType('SpecializationPivot', $mechanic->specializationsWithPivot()->firstOrFail()->pivot);
    assertType('Pivot|null', $mechanic->specializations()->firstOrCreate(['name' => 'engine'])->pivot);
}

/** What the user documents wins, here in the `@mixin` of a trait of the model. */
function documented(Supplier $supplier, MorphPivot $pivot): void
{
    assertType('MorphPivot|null', $supplier->pivot);
    $supplier->pivot = $pivot;
}

/** @param Part&object{pivot?: Pivot} $_part */
function optional_shape(Part $_part): void {}

/** The declared `$pivot` is no reason to reject a plain model, and nothing to write to. */
function plain_model(Part $part, Pivot $pivot): void
{
    optional_shape($part);
    $part->pivot = $pivot; // error: UndefinedMagicPropertyAssignment "Part::$pivot is not defined"
}

/** `wherePivot()` is a method of the relation, `$pivot` is no column for a dynamic where. */
function dynamic_where(): void
{
    MechanicSpecialization::wherePivot('level', 1); // error: UndefinedMagicMethod "::wherepivot does not exist"
}

/**
 * Invoice is on no side of a many-to-many relation and Shop only declares some. The one relation that yields Vehicle
 * is `->as('loan')`, so its pivot has that name.
 */
function no_pivot(Invoice $invoice, Shop $shop, Vehicle $vehicle): void
{
    echo $invoice->pivot::class; // error: UndefinedMagicPropertyFetch "Invoice::$pivot is not defined"
    echo $shop->pivot::class; // error: UndefinedMagicPropertyFetch "Shop::$pivot is not defined"
    echo $vehicle->pivot::class; // error: UndefinedMagicPropertyFetch "Vehicle::$pivot is not defined"
}
