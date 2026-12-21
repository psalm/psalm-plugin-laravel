<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InheritedBook extends NestedBook {}

/** @return BelongsTo<Customer, InheritedBook> */
function checkInheritedRelation(InheritedBook $book): BelongsTo
{
    $relation = $book->sharedAlias();
    /** @psalm-check-type-exact $relation = BelongsTo<Customer, InheritedBook> */
    return $relation;
}
