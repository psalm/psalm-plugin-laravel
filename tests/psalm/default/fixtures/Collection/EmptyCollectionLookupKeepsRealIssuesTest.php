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
 * TypeError for an object key even on an empty collection. The receiver is declared because since
 * Psalm 7.63 (vimeo/psalm#19238) a bare `collect()` keeps its templates open, so a wrong key there no
 * longer reaches the handler.
 *
 * @param Collection<never, never> $empty
 */
function invalid_arguments_on_empty_receivers(Collection $empty, bool $flag): bool
{
    return $empty->get(new \stdClass()) === null // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::get expects null"
        && $empty->has(new \stdClass()) // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, never>"
        && $empty->has($flag ? "it's" : new \stdClass()); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::has expects array<array-key, never>"
}

/** @param KeptLookupBag<never, never> $bag */
function user_override_keeps_issue(KeptLookupBag $bag): mixed
{
    return $bag->get('name'); // error: InvalidArgument "Argument 1 of KeptLookupBag::get expects never, but 'name' provided"
}
?>
