<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1814
 *
 * EmptyCollectionLookupIssueHandler drops only the issue quoting the never-substituted parameter.
 * Wrong lookups on populated collections, including the populated atomic of a union that also holds
 * an empty collection, and on user classes that redeclare the lookup, keep reporting.
 */
final class KeptLookupItem
{
    public string $name = '';
}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
final class KeptLookupBag extends Collection
{
    /**
     * @psalm-mutation-free
     *
     * @param TKey $key
     * @param mixed $default
     * @return mixed
     */
    #[\Override]
    public function get($key, $default = null): mixed
    {
        return parent::get($key, $default);
    }
}

/** @param Collection<int, KeptLookupItem> $items */
function populated_wrong_key(Collection $items): bool
{
    return $items->get('name') !== null // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::get expects int|null, but 'name' provided"
        && $items->has('name') // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, int>|int, but 'name' provided"
        && $items->contains(1); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::contains expects KeptLookupItem|callable[impure](KeptLookupItem, int):bool|string, but 1 provided"
}

/** @param Collection<int, KeptLookupItem>|Collection<never, never> $either */
function populated_atomic_of_union(Collection $either): bool
{
    // Exactly one issue per call: the int-keyed atomic's. The never atomic's is dropped.
    return $either->get('name') !== null && $either->has('name'); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::get expects int|null, but 'name' provided", InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, int>|int, but 'name' provided"
}

/** @param EloquentCollection<int, Customer> $customers */
function eloquent_wrong_key(EloquentCollection $customers): bool
{
    return $customers->has('name') && $customers->get('name') !== null; // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::has expects array<array-key, int>|int, but 'name' provided", InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::get expects int|null, but 'name' provided"
}

/**
 * Emptiness proves no entries exist, not that the argument is usable: array_key_exists() throws a
 * TypeError for an object key even on an empty collection.
 */
function invalid_arguments_on_empty_receivers(bool $flag): bool
{
    return collect()->get(new \stdClass()) === null // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::get expects null, but stdClass provided"
        && collect()->has(new \stdClass()) // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, never>, but stdClass provided"
        && collect()->has($flag ? "it's" : new \stdClass()); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, never>, but 'it\'s'|stdClass provided"
}

/**
 * `TValue|null` quotes `null` for TValue = never and for TValue = null alike, so the quoted type cannot
 * prove this receiver is empty.
 *
 * @param Collection<int, null> $nulls
 */
function value_template_absorbed_by_null(Collection $nulls): bool
{
    return $nulls->containsStrict('name', 1); // error: InvalidArgument "Argument 2 of Illuminate\Support\Collection::containsStrict expects null, but 1 provided"
}

/** @param KeptLookupBag<never, never> $bag */
function user_override_keeps_issue(KeptLookupBag $bag): mixed
{
    return $bag->get('name'); // error: InvalidArgument "Argument 1 of KeptLookupBag::get expects never, but 'name' provided"
}
?>
