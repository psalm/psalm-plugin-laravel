<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class LifecycleBuilder extends Builder
{
    #[\Override]
    public function withoutGlobalScopes(?array $scopes = null): static
    {
        return clone $this;
    }
}
