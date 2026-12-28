--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// Skip on Laravel < 12: Collection::chunk() gained $preserveKeys in 12.2.0, and this test calls chunk(3, false).
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.2.0');
--FILE--
<?php declare(strict_types=1);

use App\Collections\CollectionGroupingCollection;
use App\Models\CollectionGroupingModel;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TModel of Customer
 * @extends EloquentCollection<TKey, TModel>
 */
final class ChunkCustomerCollection extends EloquentCollection {}

/** @extends Collection<int, Customer> */
final class ChunkCustomerList extends Collection {}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
final class ChunkBag extends Collection
{
    public function total(): int
    {
        return $this->count();
    }
}

/** @param EloquentCollection<int, Customer> $customers */
function eloquent_collection_chunk(EloquentCollection $customers): void
{
    $_chunks = $customers->chunk(3);
    /** @psalm-check-type-exact $_chunks = EloquentCollection<int, EloquentCollection<int, Customer>&static> */

    $_while = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists);
    /** @psalm-check-type-exact $_while = EloquentCollection<int, EloquentCollection<int, Customer>&static> */
}

/** @param EloquentCollection<int, Customer> $customers */
function chunk_native_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->chunk(3);
}

/** @param EloquentCollection<int, Customer> $customers */
function split_native_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->split(2);
}

/** @param EloquentCollection<int, Customer> $customers */
function split_in_native_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->splitIn(2);
}

/** @param EloquentCollection<int, Customer> $customers */
function chunk_while_native_return(EloquentCollection $customers): EloquentCollection
{
    return $customers->chunkWhile(static fn (Customer $c): bool => $c->exists);
}

/** @param EloquentCollection<int, Customer> $customers */
function next_call_on_chunks(EloquentCollection $customers): void
{
    $_filtered = $customers->chunk(3)->filter(static fn (EloquentCollection $chunk): bool => $chunk->isNotEmpty());
    /** @psalm-check-type-exact $_filtered = EloquentCollection<int, EloquentCollection<int, Customer>&static>&static */

    $_counts = $customers->split(2)->map(static fn (EloquentCollection $group): int => $group->count());
    /** @psalm-check-type-exact $_counts = Collection<int, int<0, max>> */

    $_values = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists)->values();
    /** @psalm-check-type-exact $_values = EloquentCollection<int, EloquentCollection<int, Customer>&static>&static */
}

/** `@extends EloquentCollection<int, CollectionGroupingModel>`: Psalm 6 reads the chunks as models (vimeo/psalm#12158). */
function subclass_without_templates(CollectionGroupingCollection $items): void
{
    $_chunks = $items->chunk(2);
    /** @psalm-check-type-exact $_chunks = CollectionGroupingCollection */

    $_split = $items->split(2);
    /** @psalm-check-type-exact $_split = CollectionGroupingCollection */

    $_splitIn = $items->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = CollectionGroupingCollection */

    $_while = $items->chunkWhile(static fn (CollectionGroupingModel $m): bool => $m->exists);
    /** @psalm-check-type-exact $_while = CollectionGroupingCollection */

    foreach ($items->chunk(2)->values() as $chunk) {
        /** @psalm-check-type-exact $chunk = CollectionGroupingModel */
        $_count = $chunk->count();
    }
}

/**
 * Psalm 6: the Eloquent Collection chunk() override does not reach user subclasses (vimeo/psalm#12158), and
 * Psalm 6 cannot evaluate the Support Collection stub's `TValue is Model` conditional that covers them on
 * Psalm 7, so Laravel's `static<int, static<...>>` stays.
 *
 * @param ChunkCustomerCollection<string, Customer> $customers
 */
function user_subclass_chunk(ChunkCustomerCollection $customers): void
{
    $_keep = $customers->chunk(3);
    /** @psalm-check-type-exact $_keep = ChunkCustomerCollection<int, ChunkCustomerCollection<string, Customer>> */

    $_reindex = $customers->chunk(3, false);
    /** @psalm-check-type-exact $_reindex = ChunkCustomerCollection<int, ChunkCustomerCollection<int, Customer>> */

    foreach ($customers->chunk(3) as $chunk) {
        foreach ($chunk as $customer) {
            /** @psalm-check-type-exact $customer = Customer */
            $_id = $customer->getKey();
        }
    }
}

/**
 * A base collection stays one, also with models in it.
 *
 * @param Collection<int, Customer> $models
 */
function base_collection_chunk(Collection $models): void
{
    $_models = $models->chunk(2);
    /** @psalm-check-type-exact $_models = Collection<int, Collection<int, Customer>&static>&static */

    $_split = $models->split(2);
    /** @psalm-check-type-exact $_split = Collection<int, Collection<int, Customer>&static>&static */

    $_while = $models->chunkWhile(static fn (Customer $c): bool => $c->exists);
    /** @psalm-check-type-exact $_while = Collection<int, Collection<int, Customer>&static>&static */
}

/** Psalm 6 reads the chunks of a base subclass without templates as models too, see user_subclass_chunk(). */
function base_subclass_without_templates(ChunkCustomerList $list): void
{
    $_chunks = $list->chunk(2);
    /** @psalm-check-type-exact $_chunks = ChunkCustomerList */

    $_split = $list->split(2);
    /** @psalm-check-type-exact $_split = ChunkCustomerList */

    $_splitIn = $list->splitIn(2);
    /** @psalm-check-type-exact $_splitIn = ChunkCustomerList */

    $_while = $list->chunkWhile(static fn (Customer $c): bool => $c->exists);
    /** @psalm-check-type-exact $_while = ChunkCustomerList */
}

/**
 * Non-model values keep Laravel's own return type, including a custom collection class.
 *
 * @param ChunkBag<int, string> $bag
 * @param Collection<int, string> $strings
 */
function non_model_chunk_keeps_static(ChunkBag $bag, Collection $strings): void
{
    $_bagChunks = $bag->chunk(2);
    /** @psalm-check-type-exact $_bagChunks = ChunkBag<int, ChunkBag<int, string>> */
    $_total = $_bagChunks->total();

    $_chunks = $strings->chunk(2, false);
    /** @psalm-check-type-exact $_chunks = Collection<int, Collection<int, string>&static>&static */
}
?>
--EXPECTF--
