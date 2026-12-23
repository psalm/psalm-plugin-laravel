--FILE--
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
        return $this->keyBy($by)->first();
    }
}

/** @param Issue1884Reversed<Customer, string> $c */
function remapped_template_subclass_defers(Issue1884Reversed $c): void
{
    $_keyed = $c->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_keyed = Issue1884Reversed<Customer, array-key> */
}

/**
 * @param Collection<int, Customer> $c
 * @param (callable(Customer): mixed)|list<string> $by
 */
function callback_or_array_union_defers(Collection $c, callable|array $by): void
{
    // The list branch takes the stub's array fallback, which also holds for a list nesting several levels.
    $_grouped = $c->groupBy($by);
    /** @psalm-check-type-exact $_grouped = Collection<array-key, Collection<array-key, mixed>>|Collection<array-key, Collection<int, Customer>> */
}

/** @param Collection<int, Customer> $c */
function mixed_group_by_key_resolves_to_array_key(Collection $c): void
{
    $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown')
        ->map(fn ($g) => $g->count())
        ->sortByDesc(fn (int $n) => $n);

    $_grouped = $c->groupBy(fn ($r): mixed => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_grouped = Collection<array-key, Collection<int, Customer>> */

    $_preserved = $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown', true);
    /** @psalm-check-type-exact $_preserved = Collection<array-key, Collection<int, Customer>> */
}

/** @param Collection<string, Customer> $c */
function mixed_group_by_preserve_keys(Collection $c): void
{
    $_preserved = $c->groupBy(fn ($r) => $r->unknown_prop ?? 'unknown', true);
    /** @psalm-check-type-exact $_preserved = Collection<array-key, Collection<string, Customer>> */
}

/** @param Collection<int, Customer> $c */
function mixed_key_by_key_resolves_to_array_key(Collection $c): void
{
    $_keyed = $c->keyBy(fn ($r): mixed => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_keyed = Collection<array-key, Customer> */
}

/** @param Collection<int, Customer> $c */
function typed_callback_keeps_its_key_type(Collection $c): void
{
    $_grouped = $c->groupBy(fn (Customer $r): string => $r->getTable());
    /** @psalm-check-type-exact $_grouped = Collection<string, Collection<int, Customer>> */

    $_keyed = $c->keyBy(fn (Customer $r): string => $r->getTable());
    /** @psalm-check-type-exact $_keyed = Collection<string, Customer> */
}

function fixed_template_subclass_defers(Issue1884FixedCollection $c): void
{
    $_keyed = $c->keyBy(fn (Customer $r): mixed => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_keyed = Issue1884FixedCollection */
}

/**
 * @template C of Collection<array-key, Customer>
 * @param C $c
 * @param callable(Customer): mixed $by
 * @return C
 */
function template_receiver_defers(Collection $c, callable $by): Collection
{
    return $c->keyBy($by);
}

/**
 * @param Collection<string, Customer>&Issue1884Reversed<Customer, string> $c
 * @param callable(Customer): mixed $by
 */
function intersection_receiver_defers(Collection $c, callable $by): void
{
    $_count = $c->keyBy($by)->count();
    /** @psalm-check-type-exact $_count = int<0, max> */
}

/** @param Collection<int, Customer>|\Illuminate\Database\Eloquent\Collection<int, Customer> $c */
function receiver_union_and_chained_static_still_answer($c): void
{
    $_keyed = $c->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_keyed = Collection<array-key, Customer>|\Illuminate\Database\Eloquent\Collection<array-key, Customer> */
}

/** @param Collection<int, Customer> $c */
function chained_static_receiver_still_answers(Collection $c): void
{
    $_chained = $c->map(fn (Customer $r) => $r)->keyBy(fn ($r) => $r->unknown_prop ?? 'unknown');
    /** @psalm-check-type-exact $_chained = Collection<array-key, Customer> */
}
?>
--EXPECTF--
PossiblyInvalidArgument on line %d: Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](int, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](int):mixed provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
PossiblyInvalidArgument on line %d: Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed|list<string> provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Issue1884FixedCollection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
PossiblyInvalidArgument on line %d: Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, array-key):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided
PossiblyInvalidArgument on line %d: Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided
PossiblyInvalidArgument on line %d: Argument 1 of Issue1884Reversed::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, string):(UnitEnum|array-key)|string, but possibly different type callable[impure](App\Models\Customer):mixed provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Database\Eloquent\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
MixedArgumentTypeCoercion on line %d: Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](App\Models\Customer, int):(UnitEnum|array-key)|string, but parent type Closure[read-props|write-props|read-globals|write-globals|write-refs|io|time](App\Models\Customer):('unknown'|mixed) provided
