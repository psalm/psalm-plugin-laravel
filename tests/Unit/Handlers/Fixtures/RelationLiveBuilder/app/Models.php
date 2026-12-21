<?php

declare(strict_types=1);

namespace RelationLiveBuilderFixture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Customer extends Model {}

final class Book extends Model
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}

final class BuilderSwitch extends Model
{
    public static function useCloningBuilder(): void
    {
        self::$builder = CloningBuilder::class;
    }
}

/** @extends Builder<Customer> */
final class CloningBuilder extends Builder
{
    #[\Override]
    public function withoutGlobalScopes(?array $scopes = null): static
    {
        return clone $this;
    }
}
