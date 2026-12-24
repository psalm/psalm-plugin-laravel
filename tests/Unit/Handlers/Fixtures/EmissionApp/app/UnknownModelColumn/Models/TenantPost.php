<?php

declare(strict_types=1);

namespace ColumnListFixture\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantPost extends Model
{
    use SoftDeletes;

    protected $table = 'posts';

    #[\Override]
    protected static function booted(): void
    {
        // The common tenancy scope only adds a where, so it must not silence the check.
        static::addGlobalScope('tenant', static function (Builder $builder): void {
            $builder->where('author_id', 1);
        });
    }

    public static function viaSelf(): ?self
    {
        return self::query()->first(['typocol_self']);
    }

    public static function viaStatic(): ?static
    {
        return static::where('title', 'x')->first(['typocol_static', 'title']);
    }
}
