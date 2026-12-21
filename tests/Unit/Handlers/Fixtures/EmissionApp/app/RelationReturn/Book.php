<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

final class Book extends Model
{
    use HostedRelation;

    public ?BelongsTo $bareProperty = null;

    public function customer(?BelongsTo $alsoBare = null): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function nullableCustomer(bool $include): ?BelongsTo
    {
        if (!$include) {
            return null;
        }

        return $this->belongsTo(Customer::class);
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    public function unresolvedMorph(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param class-string<Model> $related */
    public function dynamicRelated(string $related): BelongsTo
    {
        return $this->belongsTo($related);
    }

    /** @param class-string<Model> $intermediate */
    public function dynamicIntermediate(string $intermediate): HasManyThrough
    {
        return $this->hasManyThrough(Customer::class, $intermediate);
    }

    public function superclass(): Relation
    {
        return $this->belongsTo(Customer::class);
    }

    public function differentRelation(): HasOne
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo */
    public function docblock(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function union(): BelongsTo|int
    {
        return $this->belongsTo(Customer::class);
    }

    public function collection(): Collection
    {
        return \collect([1]);
    }
}

function checkRelations(Book $book, bool $include): void
{
    $customer = $book->customer();
    /** @psalm-check-type-exact $customer = BelongsTo<Customer, Book> */
    $nullable = $book->nullableCustomer($include);
    /** @psalm-check-type-exact $nullable = BelongsTo<Customer, Book>|null */
    $customers = $book->customers();
    /** @psalm-check-type-exact $customers = BelongsToMany<Customer, Book, Pivot, 'pivot'> */
    \array_key_exists(new \stdClass(), []);
}
