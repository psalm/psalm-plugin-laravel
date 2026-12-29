<?php // a property typed as a bare shared builder leaks TModel (#2731)

declare(strict_types=1);

namespace App\Sandbox\SharedUntypedBuilderProperty;

use App\Builders\SharedUntypedBuilder;
use App\Models\SharedUntypedBuilderModelOne;
use App\Models\SharedUntypedBuilderModelTwo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Current, wrong output: the correct code below must pass. The cause is in Psalm, see the limits in
 * {@see \Psalm\LaravelPlugin\Handlers\Eloquent\CustomBuilderMethodHandler::bindModelTemplates()}.
 */
final class SharedHolder
{
    public function __construct(private SharedUntypedBuilder $builder) {}

    /** @return Collection<int, Model> */ // error: InvalidReturnType "TModel:App\Builders\SharedUntypedBuilder"
    public function all(): Collection
    {
        return $this->builder->get(); // error: InvalidReturnStatement "TModel:App\Builders\SharedUntypedBuilder"
    }
}

/** Both models, so that a run of this file alone also sees the builder as shared. */
function share_the_builder(): void
{
    new SharedHolder(SharedUntypedBuilderModelOne::query());
    new SharedHolder(SharedUntypedBuilderModelTwo::query());
}
