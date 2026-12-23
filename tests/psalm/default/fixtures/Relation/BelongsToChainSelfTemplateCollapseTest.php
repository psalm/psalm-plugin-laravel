<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regression test for https://github.com/psalm/psalm-plugin-laravel/issues/913 (now fixed).
 *
 * Chaining a Builder/Relation method directly off $this->belongsTo(...) inside a relation
 * method used to collapse the receiver to `mixed` and raise MixedMethodCall.
 *
 * Root cause: stubs/common/Database/Eloquent/Concerns/HasRelationships.phpstub declared
 * belongsTo(): BelongsTo<TRelatedModel, $this>, and on the Psalm 7 beta of the time the
 * chained intermediate type degraded to mixed. Psalm 7.2 resolves `$this` and `static`
 * identically here (both `Order&static` on a non-final model).
 *
 * The fix has two halves (see the stub-authoring rules in AGENTS.md and Relation.phpstub):
 *  1. belongsTo() returns BelongsTo<TRelatedModel, static> (static IS substituted on chaining).
 *  2. TDeclaringModel is @template-covariant across the relation stubs, so the inferred
 *     BelongsTo<Customer, Order&static> on a non-final model satisfies the call-site
 *     @return BelongsTo<Customer, self> (covariance: Order&static <: Order). Without (2) this
 *     regresses to InvalidReturnStatement. Order below is deliberately NON-final so the
 *     covariance requirement is actually exercised (a final model collapses static to self).
 */
class Customer extends Model
{
}

class Order extends Model
{
    /**
     * The exact shape reported in #913. Must type-check with no MixedMethodCall and no
     * InvalidReturnStatement.
     *
     * @return BelongsTo<Customer, self>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}

/**
 * Callers of the declared method see the clean declared return type (self resolves to Order,
 * not Order&static, because self is not late-static-bound).
 */
function call_913_via_method(Order $order): void
{
    $_relation = $order->customer();
                                                                           \Psalm\Testing\assertType('BelongsTo<Customer, Order>', $_relation);
}

/**
 * The raw stub chain (what the method above wraps). belongsTo() returns `static` as the declaring
 * model, which Psalm binds to Order because `$order` is not late static. The #913 collapse to
 * `mixed` is gone.
 */
function call_913_raw_chain(Order $order): void
{
    $_relation = $order->belongsTo(Customer::class)->withoutGlobalScopes();
                                                                           \Psalm\Testing\assertType('BelongsTo<Customer, Order>', $_relation);
}

?>
