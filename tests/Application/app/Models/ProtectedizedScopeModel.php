<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicScope;
use Illuminate\Database\Eloquent\Model;

/**
 * An outside static call to the trait's `#[Scope]` forwards through `__callStatic`
 * because the adaptation makes the method protected.
 */
class ProtectedizedScopeModel extends Model
{
    use HasPublicScope {
        published as protected;
    }

    protected $table = 'protectedized_scope_models';
}
