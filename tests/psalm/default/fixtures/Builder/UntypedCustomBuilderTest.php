<?php // a custom builder without @extends keeps the model of the call (#2731)

declare(strict_types=1);

namespace App\Sandbox\UntypedCustomBuilder;

use App\Builders\MechanicBuilder;
use App\Builders\SharedUntypedBuilder;
use App\Builders\UntypedBuilder;
use App\Models\Mechanic;
use App\Models\SharedUntypedBuilderModelOne;
use App\Models\SharedUntypedBuilderModelTwo;
use App\Models\UntypedBuilderModel;
use Illuminate\Database\Eloquent\Model;

use function Psalm\Testing\assertType;

function single_model(): void
{
    assertType('\App\Models\UntypedBuilderModel|null', UntypedBuilderModel::query()->first());
    assertType('\Illuminate\Database\Eloquent\Collection<int, \App\Models\UntypedBuilderModel>', UntypedBuilderModel::query()->get());
    assertType('\App\Models\UntypedBuilderModel|null', UntypedBuilderModel::query()->published()->first());
    assertType('\App\Models\UntypedBuilderModel|null', UntypedBuilderModel::where('id', 1)->first());

    UntypedBuilderModel::query()->missingMethod(); // error: UndefinedMagicMethod "Magic method App\Builders\UntypedBuilder::missingmethod does not exist"
}

function shared(): void
{
    assertType('\App\Models\SharedUntypedBuilderModelOne|null', SharedUntypedBuilderModelOne::query()->first());
    assertType('\App\Models\SharedUntypedBuilderModelTwo|null', SharedUntypedBuilderModelTwo::query()->first());
    assertType('\App\Models\SharedUntypedBuilderModelTwo|null', SharedUntypedBuilderModelTwo::where('id', 1)->first());
    assertType('\App\Models\SharedUntypedBuilderModelTwo|null', SharedUntypedBuilderModelTwo::query()->active()->first());
}

function bare_single(UntypedBuilder $builder): void
{
    assertType('\App\Models\UntypedBuilderModel|null', $builder->first());
}

function bare_shared(SharedUntypedBuilder $builder): void
{
    assertType('\Illuminate\Database\Eloquent\Model|null', $builder->first());
    assertType('\Illuminate\Database\Eloquent\Model|null', $builder->active()->first());
    assertType('\Illuminate\Database\Eloquent\Model|null', $builder->withTrashed()->first());
}

final class BarePropertyHolder
{
    public function __construct(private UntypedBuilder $builder) {}

    public function read(): void
    {
        assertType('\App\Models\UntypedBuilderModel|null', $this->builder->first());
    }
}

function redundant_check_is_as_with_extends(): void
{
    if (UntypedBuilderModel::query()->firstOrFail() instanceof UntypedBuilderModel) { // error: RedundantConditionGivenDocblockType
    }
}

/** @param MechanicBuilder<Model> $builder */
function templated_builder_is_unchanged(MechanicBuilder $builder): void
{
    Mechanic::query();
    // As before #2731: only a builder the plugin made generic looks a scope up without a model.
    $builder->experienced(); // error: UndefinedMagicMethod "Magic method App\Builders\MechanicBuilder::experienced does not exist"
}

function pass_the_query(): void
{
    bare_single(UntypedBuilderModel::query());
    bare_shared(SharedUntypedBuilderModelTwo::query());
}
