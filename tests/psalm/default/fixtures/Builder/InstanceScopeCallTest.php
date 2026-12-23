<?php declare(strict_types=1);

use App\Models\Contract;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Instance scope calls on the base Builder (Customer::query()->active()) must
 * resolve to Builder<Model> instead of mixed, with the scope's params (minus
 * the leading $query) used for argument checking.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/pull/1032
 */

/** Legacy scopeActive() called on a builder instance. */
function test_legacy_scope_on_builder(): void
{
    $_result = Customer::query()->active();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Modern #[Scope] attribute method called on a builder instance. */
function test_scope_attribute_on_builder(): void
{
    $_result = Customer::query()->verified();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Chained scopes keep the model template. */
function test_chained_scopes(): void
{
    $_result = Customer::query()->active()->verified();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Downstream aggregate narrowing works through a scope chain. */
function test_scope_chain_to_sum(): void
{
    $_result = Customer::query()->active()->sum('vehicles_count');
                                                  \Psalm\Testing\assertType('int', $_result);
}

/** Scope with a parameter: the arg after $query is accepted. */
function test_scope_with_arg(): void
{
    $_result = Customer::query()->ofName('Ada');
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Scope args are type-checked against the scope's declared params. */
function test_scope_wrong_arg_type(): void
{
    $_result = Customer::query()->ofName(123); // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Builder::ofname expects string, but 123 provided"
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Extra args beyond the scope's params are rejected. */
function test_scope_too_many_args(): void
{
    $_result = Customer::query()->ofName('Ada', 'extra'); // error: TooManyArguments "Too many arguments for Illuminate\Database\Eloquent\Builder::ofname - expecting 1 but saw 2"
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Missing required scope args are rejected. */
function test_scope_too_few_args(): void
{
    $_result = Customer::query()->ofName(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Eloquent\Builder::ofname - expecting name to be passed"
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Scope param with a default value: a zero-arg call is fine. */
function test_scope_default_param(): void
{
    $_result = Customer::query()->ofStatus();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Scope declared on an abstract parent model resolves params from the declaring class. */
function test_inherited_scope(): void
{
    $_result = Contract::query()->signedBetween(now(), now());
                                                                \Psalm\Testing\assertType('Builder<Contract>', $_result);
}

/** Scope hosted in a trait used by the model. */
function test_trait_scope(): void
{
    $_result = Contract::query()->flagged();
                                                                \Psalm\Testing\assertType('Builder<Contract>', $_result);
}

/**
 * Negative: a nonexistent method on a base Builder instance must not be typed by the
 * widened provider. It still resolves to mixed via Builder::__call (Psalm doesn't
 * report UndefinedMagicMethod here on master either).
 */
function test_nonexistent_method_on_builder(): void
{
    $_result = Customer::query()->completelyFakeMethod();
                                                    \Psalm\Testing\assertType('mixed', $_result);
}
?>
