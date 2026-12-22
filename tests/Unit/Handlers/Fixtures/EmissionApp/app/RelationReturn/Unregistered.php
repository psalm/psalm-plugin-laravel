<?php

declare(strict_types=1);

namespace UnregisteredRelationFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use RelationReturnFixture\Book;
use RelationReturnFixture\NonModelHostedRelation;
use RelationReturnFixture\Publisher;
use RelationReturnFixture\UnregisteredHostedRelation;

final class Unregistered extends Model
{
    use UnregisteredHostedRelation;

    private Book $book;

    /** @return BelongsTo<Publisher, Book> */
    public function registeredPublisher(): BelongsTo
    {
        return $this->book->publisher();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

final class ForeignRelation
{
    use NonModelHostedRelation;

    /** @return BelongsTo<Customer, Book> */
    private function belongsTo(string $related): BelongsTo
    {
        return (new Book())->customer();
    }

    public function customer(Book $book): BelongsTo
    {
        return $book->customer();
    }
}

function bareCollection(): Collection
{
    return \collect([1]);
}
