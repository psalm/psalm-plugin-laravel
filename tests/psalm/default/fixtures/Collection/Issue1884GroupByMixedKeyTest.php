<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use App\Models\Customer;

// A declared `callable(...): mixed` argument breaks the `TNewKey` / `TGroupKey` bound Laravel gives
// keyBy() / groupBy(), so Psalm checks it against the bound (vimeo/psalm#13447): PossiblyInvalidArgument.
// A closure returning mixed is not reported.

/** @extends Collection<string, Customer> */
final class Issue1884FixedCollection extends Collection {}

/**
 * @template V
 * @template K of array-key
 * @extends Collection<K, V>
 */
final class Issue1884Reversed extends Collection
{
    /**
     * @psalm-if-this-is Collection<string, int>
     * @param callable(int): mixed $by
     */
    public function firstKeyed(callable $by): ?int
    {
        return $this->keyBy($by)->first(); // error: PossiblyInvalidArgument "Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](int, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](int):mixed provided"
    }
}

/** @param Issue1884Reversed<Customer, string> $c */
function remapped_template_subclass_defers(Issue1884Reversed $c): void
{
    $_keyed = $c->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                                    \Psalm\Testing\assertType('Issue1884Reversed<Customer, array-key>', $_keyed);
}

/**
 * @param Collection<int, Customer> $c
 * @param (callable(Customer): mixed)|list<string> $by
 */
function callback_or_array_union_defers(Collection $c, callable|array $by): void
{
    // The list branch takes the stub's array fallback, which also holds for a list nesting several levels.
    $_grouped = $c->groupBy($by); // error: PossiblyInvalidArgument "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed|list<string> provided"
                                                                                                                                                    \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>|Collection<array-key, Collection<int, Customer>>', $_grouped);
}

/** @param Collection<int, Customer> $c */
function mixed_group_by_key_resolves_to_array_key(Collection $c): void
{
    $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown') // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
        ->map(fn ($g) => $g->count())
        ->sortByDesc(fn (int $n) => $n);

    $_grouped = $c->groupBy(fn ($r): mixed => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                                               

    $_preserved = $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown', true); \Psalm\Testing\assertType('Collection<array-key, Collection<int, Customer>>', $_grouped); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                                                  \Psalm\Testing\assertType('Collection<array-key, Collection<int, Customer>>', $_preserved);
}

/** @param Collection<string, Customer> $c */
function mixed_group_by_preserve_keys(Collection $c): void
{
    $_preserved = $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown', true); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                                                     \Psalm\Testing\assertType('Collection<array-key, Collection<string, Customer>>', $_preserved);
}

/** @param Collection<int, Customer> $c */
function mixed_key_by_key_resolves_to_array_key(Collection $c): void
{
    $_keyed = $c->keyBy(fn ($r): mixed => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                             \Psalm\Testing\assertType('Collection<array-key, Customer>', $_keyed);
}

/** @param Collection<int, Customer> $c */
function typed_callback_keeps_its_key_type(Collection $c): void
{
    $_grouped = $c->groupBy(fn (Customer $r): string => $r->getTable());
                                                                                            

    $_keyed = $c->keyBy(fn (Customer $r): string => $r->getTable()); \Psalm\Testing\assertType('Collection<string, Collection<int, Customer>>', $_grouped);
                                                                          \Psalm\Testing\assertType('Collection<string, Customer>', $_keyed);
}

function fixed_template_subclass_defers(Issue1884FixedCollection $c): void
{
    $_keyed = $c->keyBy(fn (Customer $r): mixed => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Issue1884FixedCollection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                      \Psalm\Testing\assertType('Issue1884FixedCollection', $_keyed);
}

/**
 * @template C of Collection<array-key, Customer>
 * @param C $c
 * @param callable(Customer): mixed $by
 * @return C
 */
function template_receiver_defers(Collection $c, callable $by): Collection
{
    return $c->keyBy($by); // error: PossiblyInvalidArgument "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, array-key):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided"
}

/**
 * @param Collection<string, Customer>&Issue1884Reversed<Customer, string> $c
 * @param callable(Customer): mixed $by
 */
function intersection_receiver_defers(Collection $c, callable $by): void
{
    $_count = $c->keyBy($by)->count(); // error: PossiblyInvalidArgument "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided", PossiblyInvalidArgument "Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided"
                                                         \Psalm\Testing\assertType('int<0, max>', $_count);
}

/** @param Collection<int, Customer>|\Illuminate\Database\Eloquent\Collection<int, Customer> $c */
function receiver_union_and_chained_static_still_answer($c): void
{
    $_keyed = $c->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Database\Eloquent\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided", MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                                                                                           \Psalm\Testing\assertType('Collection<array-key, Customer>|\\Illuminate\\Database\\Eloquent\\Collection<array-key, Customer>', $_keyed);
}

/** @param Collection<int, Customer> $c */
function chained_static_receiver_still_answers(Collection $c): void
{
    $_chained = $c->map(fn (Customer $r) => $r)->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown'); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided"
                                                                               \Psalm\Testing\assertType('Collection<array-key, Customer>', $_chained);
}
?>
