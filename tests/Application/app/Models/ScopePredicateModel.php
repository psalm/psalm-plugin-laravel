<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Overrides the `#[Scope]` test `Model::__callStatic()` runs before it forwards a static call to an instance. */
final class ScopePredicateModel extends Model
{
    /** @inheritDoc */
    #[\Override]
    protected static function isScopeMethodWithAttribute(string $method)
    {
        return parent::isScopeMethodWithAttribute($method);
    }
}
