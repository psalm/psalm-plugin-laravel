<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\HigherOrderTapProxy;
use Illuminate\Support\Stringable;

/**
 * Regression tests for Conditionable::when()/unless() and Tappable::tap().
 *
 * Without stubs these methods return mixed, breaking all fluent chains.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/704
 */

// --- Eloquent Builder ---

/**
 * when() on an Eloquent Builder must preserve the builder type, not return mixed.
 * Before the stub, ->where() after ->when() would produce MixedMethodCall.
 */
function test_eloquent_builder_when_fluent_chain(): void
{
    Customer::query()
        ->when(false, null, null)
        ->where('active', true)
        ->paginate();
}

/** unless() on an Eloquent Builder must preserve the builder type, not return mixed. */
function test_eloquent_builder_unless_fluent_chain(): void
{
    Customer::query()
        ->unless(true, null, null)
        ->where('active', true)
        ->paginate();
}

/**
 * when() on a typed Builder variable returns the same builder type ($this).
 *
 * @param Builder<Customer> $builder
 */
function test_eloquent_builder_when_return_type(Builder $builder): void
{
    $_result = $builder->when(false, null, null);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * unless() on a typed Builder variable returns the same builder type ($this).
 *
 * @param Builder<Customer> $builder
 */
function test_eloquent_builder_unless_return_type(Builder $builder): void
{
    $_result = $builder->unless(true, null, null);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * Regression: real two-parameter callback must not collapse the return type to mixed.
 * This is the exact pattern from issue #704 — Psalm previously returned mixed here
 * because TWhenReturnType resolved to mixed when inferred from the callback return.
 *
 * @param Builder<Customer> $query
 * @param string|null $search
 */
function test_eloquent_builder_when_with_real_callback(Builder $query, ?string $search): void
{
    $_result = $query->when(
        $search,
        fn(Builder $q, string $v) => $q->where('name', 'like', "%$v%")
    );
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * unless() with a real callback must also preserve the builder type.
 *
 * @param Builder<Customer> $query
 */
function test_eloquent_builder_unless_with_real_callback(Builder $query): void
{
    $_result = $query->unless(
        false,
        fn(Builder $q, bool $_v) => $q->where('deleted_at', null)
    );
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * Issue #993 reproducer: when() at the tail of a function returning the parameterized
 * Builder. A same-type callback must stay `Builder<Customer>` — no mixed collapse, no
 * LessSpecificReturnStatement against the declared return.
 *
 * @param Builder<Customer> $query
 * @return Builder<Customer>
 */
function test_eloquent_builder_when_returned_directly(Builder $query, ?string $search): Builder
{
    return $query->when($search, function (Builder $q, string $term): Builder {
        return $q->where('name', 'like', "%{$term}%");
    });
}

/**
 * Mirror of the #993 reproducer for unless().
 *
 * @param Builder<Customer> $query
 * @return Builder<Customer>
 */
function test_eloquent_builder_unless_returned_directly(Builder $query, bool $skip): Builder
{
    return $query->unless($skip, function (Builder $q, bool $_v): Builder {
        return $q->where('active', true);
    });
}

// --- Query\Builder (via BuildsQueries trait) ---

/**
 * Query\Builder uses Conditionable via BuildsQueries — fluent chain must not break.
 * This validates that the trait stub propagates through the indirect inheritance path.
 */
function test_query_builder_when_fluent_chain(QueryBuilder $builder): void
{
    $builder
        ->when(false, null, null)
        ->where('active', true)
        ->get();
}

/** when() on Query\Builder returns the same builder type ($this). */
function test_query_builder_when_return_type(QueryBuilder $builder): void
{
    $_result = $builder->when(false, null, null);
                                                                                \Psalm\Testing\assertType('Illuminate\\Database\\Query\\Builder', $_result);
}

// --- Collection ---

/** when() on Collection must preserve the collection type, not return mixed. */
function test_collection_when_fluent_chain(): void
{
    /** @var Collection<int, string> $collection */
    $collection = new Collection(['a', 'b', 'c']);
    $_result = $collection->when(false, null, null);
                                                                     
    $_result->values(); \Psalm\Testing\assertType('Collection<int, string>', $_result);
}

// --- Stringable ---

/** when() on Stringable must preserve Stringable, not return mixed. */
function test_stringable_when_fluent_chain(): void
{
    $_result = (new Stringable('hello'))->when(false, null, null);
                                                         \Psalm\Testing\assertType('Stringable', $_result);
}

// --- Callback-return shapes (ConditionableWhenHandler, #993) ---

/** Callback returns void → stays on the calling class. */
function test_when_callback_void(): void
{
    $_result = (new Stringable('hello'))->when(true, static function (Stringable $_s): void {
        // no-op
    });
                                                         \Psalm\Testing\assertType('Stringable', $_result);
}

/** Callback returns null → stays on the calling class (Laravel collapses null via ?? $this). */
function test_when_callback_returns_null(): void
{
    $_result = (new Stringable('hello'))->when(true, static function (Stringable $_s) { return null; });
                                                         \Psalm\Testing\assertType('Stringable', $_result);
}

/** Callback returns a type the receiver is NOT → narrows to `$this | <callback-return>`. */
function test_when_callback_returns_int(): void
{
    $_result = (new Stringable('hello'))->when(true, static function (Stringable $_s): int { return random_int(0, 10); });
                                                                    \Psalm\Testing\assertType('Stringable|int<0, 10>', $_result);
}

/**
 * Callback returns the same class as the receiver → defers to `$this` (stays Builder<Customer>),
 * not widened to `Builder<Customer>|Builder<Model>`.
 *
 * @param Builder<Customer> $query
 */
function test_when_builder_callback_returns_builder(Builder $query): void
{
    $_result = $query->when(true, static function (Builder $q): Builder {
        return $q->whereNull('name');
    });
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

// --- Tappable::tap() ---

/** tap() with a callback returns $this — preserves the calling type in the chain. */
function test_stringable_tap_with_callback(): void
{
    $_result = (new Stringable('hello'))->tap(static function (Stringable $s): void {
        echo (string) $s;
    });
                                                         \Psalm\Testing\assertType('Stringable', $_result);
}

/**
 * tap() without a callback returns the higher-order proxy generic over the target. The stub's
 * conditional return discriminates on `$callback is null`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1110
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1760
 */
function test_tap_without_callback(): void
{
    $_result = (new Stringable('hello'))->tap();
                                                                              \Psalm\Testing\assertType('HigherOrderTapProxy<Stringable>', $_result);
}
/**
 * tap() on Http\Client\Response (another Tappable user) confirms trait-level application
 * is not limited to Stringable.
 */
function test_response_tap_with_callback(Response $response): void
{
    $_result = $response->tap(static function (Response $r): void {
        $r->status();
    });
                                                       \Psalm\Testing\assertType('Response', $_result);
}
?>
