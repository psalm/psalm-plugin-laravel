<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\DirectScopeModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pins union-LHS scope resolution.
 *
 * Psalm dispatches the method per atomic of the LHS union and, since 7.31, hands each dispatch the
 * template params of its own atomic, so every arm resolves its own model's scope instead of the
 * FIRST model's (which would drop the other arm and check arguments against the wrong model).
 *
 * Customer (legacy scopeActive) and DirectScopeModel (#[Scope] active) both declare an `active`
 * scope and are base-Builder models, so the ternary below yields Builder<Customer>|Builder<
 * DirectScopeModel>, the 2-distinct-generic shape, and the call keeps both arms.
 */

/** Single Builder generic: the scope resolves to Builder<Customer>. */
function test_single_builder_scope_resolves(): void
{
    $b = Customer::query();
    $_result = $b->active();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Union of 2 distinct Builder generics, both declaring `active`: each arm resolves its own scope. */
function test_union_distinct_builder_generics_resolve_per_arm(bool $cond): void
{
    $b = $cond ? Customer::query() : DirectScopeModel::query();
    $_result = $b->active();
                                                                                          \Psalm\Testing\assertType('Builder<Customer>|Builder<DirectScopeModel>', $_result);
}
?>
