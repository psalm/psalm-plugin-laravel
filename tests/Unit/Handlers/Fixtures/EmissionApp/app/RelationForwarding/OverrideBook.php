<?php

declare(strict_types=1);

namespace RelationForwardingFixture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RelationReturnFixture\Publisher;

final class OverrideBook extends Model
{
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class)->withoutGlobalScopes();
    }

    /**
     * @template TRelated of Model
     * @param Builder<TRelated> $query
     */
    #[\Override]
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation)
    {
        return parent::newBelongsTo($query, $child, 'owner_id', $ownerKey, $relation);
    }
}
