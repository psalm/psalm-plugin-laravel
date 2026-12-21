<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

interface PublisherSource
{
    /** @return BelongsTo<Publisher, Model> */
    public function inheritedPublisher(): BelongsTo;
}

class OpenTargetBook extends Model implements PublisherSource
{
    private Book $book;

    #[\Override]
    public function inheritedPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->inheritedPublisher();
    }

    public function overriddenPublisher(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function delegatedPublisher(): BelongsTo
    {
        return $this->book->publisher();
    }

    /** @return BelongsTo<Publisher, Book> */
    public function checkPublisher(): BelongsTo
    {
        $relation = $this->delegatedPublisher();
        /** @psalm-check-type-exact $relation = BelongsTo<Publisher, Book> */
        return $relation;
    }
}
