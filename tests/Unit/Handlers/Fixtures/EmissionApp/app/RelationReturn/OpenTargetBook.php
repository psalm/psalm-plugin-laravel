<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

interface PublisherSource
{
    /** @return BelongsTo<Publisher, Model> */
    public function inheritedPublisher(): BelongsTo;
}

class OpenTargetBook extends Model implements PublisherSource
{
    private Book $book;
    private ConcreteTargetBook $nestedBook;

    #[\Override]
    public function inheritedPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->inheritedPublisher();
    }

    public function orderedCustomers(): HasMany
    {
        return $this->hasMany(Customer::class)->where('active', true)->orderBy('id')->latest();
    }

    public function lateBoundVolumes(): HasMany
    {
        return $this->hasMany(static::class);
    }

    public function overriddenPublisher(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function delegatedPublisher(): BelongsTo
    {
        return $this->book->publisher();
    }

    public function lexicallyPrivatePublisher(ConcreteTargetBook $book): BelongsTo
    {
        $this->nestedBook = $book;

        return $this->nestedBook->shadowedPublisher();
    }

    /** @return BelongsTo<Customer, $this> */
    private function shadowedPublisher(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Publisher, Book> */
    public function checkPublisher(): BelongsTo
    {
        $relation = $this->delegatedPublisher();
        /** @psalm-check-type-exact $relation = BelongsTo<Publisher, Book> */
        return $relation;
    }
}
