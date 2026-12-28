<?php declare(strict_types=1);

use App\Models\CollidingScopeModel;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use function Psalm\Testing\assertType;

/**
 * Known limitation: `scopeEnforceOrderBy()` is named like a protected builder method. Laravel runs the scope and
 * returns the relation, but the call is typed as the builder. See the caveat on MethodForwardingHandler.
 *
 * @param HasMany<CollidingScopeModel, Customer> $relation
 */
function scope_named_like_a_protected_builder_method(HasMany $relation): void
{
    $_ = $relation->enforceOrderBy(1);
    assertType('Illuminate\\Database\\Eloquent\\Builder<App\\Models\\CollidingScopeModel>', $_);
}
?>
