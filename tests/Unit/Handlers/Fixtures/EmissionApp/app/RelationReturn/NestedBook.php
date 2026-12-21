<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait NestedSharedRelations
{
    use SharedRelations;
}

trait ReplacementRelations
{
    public function adaptedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

class NestedBook extends Model
{
    use NestedSharedRelations, ReplacementRelations {
        NestedSharedRelations::sharedCustomer as sharedAlias;
        ReplacementRelations::adaptedCustomer insteadof NestedSharedRelations;
        NestedSharedRelations::adaptedCustomer as displacedAlias;
    }

    /** @return BelongsTo<Customer, NestedBook> */
    public function customer(): BelongsTo
    {
        throw new \LogicException();
    }

    /** @return BelongsTo<Customer, NestedBook> */
    public function secondTarget(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

/** @return BelongsTo<Customer, InheritedBook> */
function checkNestedRelations(NestedBook $book, InheritedBook $inherited): BelongsTo
{
    $sharedCustomer = $book->sharedCustomer();
    /** @psalm-check-type-exact $sharedCustomer = BelongsTo<Customer, NestedBook> */
    $sharedAlias = $book->sharedAlias();
    /** @psalm-check-type-exact $sharedAlias = BelongsTo<Customer, NestedBook> */
    $adaptedCustomer = $book->adaptedCustomer();
    /** @psalm-check-type-exact $adaptedCustomer = BelongsTo<Customer, NestedBook> */
    $inheritedAlias = $inherited->sharedAlias();
    /** @psalm-check-type-exact $inheritedAlias = BelongsTo<Customer, InheritedBook> */
    return $inheritedAlias;
}
