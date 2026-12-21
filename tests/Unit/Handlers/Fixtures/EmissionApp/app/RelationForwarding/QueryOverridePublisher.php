<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class QueryOverridePublisher extends Model
{
    /** @return Builder<static> */
    #[\Override]
    public function newQuery(): Builder
    {
        return parent::newQuery()->where('published', true);
    }
}
