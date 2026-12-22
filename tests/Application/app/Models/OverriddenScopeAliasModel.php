<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

final class OverriddenScopeAliasModel extends PrivatizedScopeModel
{
    /** @param Builder<PrivatizedScopeModel> $query */
    #[\Override]
    protected function visible(Builder $query): void
    {
        $query->where('visible', true);
    }

    /** @param Builder<self> $query */
    public function scopeVisible(Builder $query, string $role): int
    {
        return $query->where('role', $role)->count();
    }
}
