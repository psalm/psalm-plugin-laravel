<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ConcreteTargetBook extends OpenTargetBook
{
    private self $book;

    public function shadowedPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    #[\Override]
    public function overriddenPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }
}
