<?php declare(strict_types=1);

use App\Builders\WorkOrderBuilder;
use App\Models\Invoice;
use App\Models\WorkOrder;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Issue #216: @psalm-variadic methods should accept variadic args when called
 * statically on Models or through Relation __call forwarding.
 *
 * Query\Builder::select() uses @psalm-variadic (internally func_get_args()).
 * ModelMethodHandler::getParamsWithVariadicFlag() propagates the storage-level
 * flag to the parameter level so Psalm allows extra arguments.
 */

// --- Model static calls (ModelMethodHandler) ---

/** Static call with multiple string args — the original #216 case. */
function test_static_select_variadic(): void
{
    $_result = Customer::select('name', 'email');
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Static call with array arg. */
function test_static_select_array(): void
{
    $_result = Customer::select(['name', 'email']);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** addSelect() is also @psalm-variadic. */
function test_static_addselect_variadic(): void
{
    $_result = Customer::addSelect('name', 'email');
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** distinct() has zero formal params — purely func_get_args(). */
function test_static_distinct_variadic(): void
{
    $_result = Customer::distinct('name');
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Custom builder model returns WorkOrderBuilder<WorkOrder>, not base Builder. */
function test_custom_builder_static_select_variadic(): void
{
    $_result = WorkOrder::select('title', 'body');
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

// --- Arity preservation: required params still enforced ---

/** addSelect($column) requires at least one arg — variadic flag must not relax arity. */
function test_addselect_zero_args_still_fails(): void
{
    $_result = Customer::addSelect(); // error: TooFewArguments "Too few arguments for App\Models\Customer::addselect - expecting column to be passed"
}

/** Non-variadic methods must still reject extra args. */
function test_non_variadic_too_many_args(): void
{
    $_result = Customer::orderBy('name', 'asc', 'extra'); // error: TooManyArguments "Too many arguments for App\Models\Customer::orderby - expecting 2 but saw 3"
}

// --- Relation instance calls (MethodForwardingHandler) ---

/** select() has its own stub on Relation — exercises Path 1 (mixin interception). */
/** @param HasOne<Invoice, WorkOrder> $r */
function test_relation_select_variadic(HasOne $r): void
{
    $_result = $r->select('name', 'email');
                                                                         \Psalm\Testing\assertType('HasOne<Invoice, WorkOrder>', $_result);
}

/** addSelect/distinct go through Path 2 (MethodForwardingHandler __call). */
/** @param HasOne<Invoice, WorkOrder> $r */
function test_relation_addselect_variadic(HasOne $r): void
{
    $_result = $r->addSelect('name', 'email');
                                                                         \Psalm\Testing\assertType('HasOne<Invoice, WorkOrder>', $_result);
}

/** @param HasOne<Invoice, WorkOrder> $r */
function test_relation_distinct_variadic(HasOne $r): void
{
    $_result = $r->distinct('name');
                                                                         \Psalm\Testing\assertType('HasOne<Invoice, WorkOrder>', $_result);
}
?>
