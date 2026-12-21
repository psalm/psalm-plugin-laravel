<?php

declare(strict_types=1);

namespace UnregisteredRelationFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use RelationReturnFixture\Book;

final class Unregistered extends Model
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

final class ForeignRelation
{
    public function customer(Book $book): BelongsTo
    {
        return $book->customer();
    }
}

function bareCollection(): Collection
{
    return \collect([1]);
}
