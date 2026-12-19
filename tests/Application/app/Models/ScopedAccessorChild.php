<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasParentAncestor;
use App\Models\Concerns\HasTypedItems;

/** Queried subclass: trait accessors of its own and of its parent. */
final class ScopedAccessorChild extends ScopedAccessorBase
{
    /** @use HasTypedItems<int> */
    use HasTypedItems;
    use HasParentAncestor;
}
