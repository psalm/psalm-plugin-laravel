<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Calls that a relation forwards to the custom builder of its related model (#2664). */
final class Remark extends Model
{
    /** @return HasMany<Remark, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class);
    }

    #[\Override]
    public function newEloquentBuilder($query): RemarkBuilder
    {
        return new RemarkBuilder($query);
    }
}

/**
 * @template TModel of Model
 * @extends Builder<TModel>
 */
abstract class RemarkBuilderBase extends Builder
{
    public function parentForwarded(): static
    {
        return $this->where('a', 1);
    }
}

trait FiltersRemarks
{
    public function traitForwarded(): static
    {
        return $this->where('a', 1);
    }
}

/** @extends RemarkBuilderBase<Remark> */
final class RemarkBuilder extends RemarkBuilderBase
{
    use FiltersRemarks;

    public function forwarded(): self
    {
        return $this->where('a', 1);
    }

    public function forwardedAfterWhere(): self
    {
        return $this->where('a', 1);
    }

    public function forwardedFromTemplate(): self
    {
        return $this->where('a', 1);
    }

    public function forwardedDiscarded(): int
    {
        return $this->count();
    }

    public function forwardedCount(): int
    {
        return $this->count();
    }

    public function neverForwarded(): self
    {
        return $this->where('a', 1);
    }

    /** The relation declares it, so Laravel never forwards the call. */
    public function addConstraints(): int
    {
        return 1;
    }
}

function readReplies(Remark $remark): int
{
    $remark->replies()->addConstraints();
    $remark->replies()->forwardedDiscarded();

    return $remark->replies()->forwarded()->count()
        + $remark->replies()->where('a', 1)->forwardedAfterWhere()->count()
        + $remark->replies()->traitForwarded()->count()
        + $remark->replies()->parentForwarded()->count()
        + $remark->replies()->forwardedCount();
}
