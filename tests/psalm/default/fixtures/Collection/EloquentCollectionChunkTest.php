<?php declare(strict_types=1);

use App\Collections\CollectionGroupingCollection;
use App\Models\CollectionGroupingModel;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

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

    $_while = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists);
    assertType('EloquentCollection<int, EloquentCollection<int, Customer>>', $_chunks);
    assertType('EloquentCollection<int, EloquentCollection<int, Customer>>', $_while);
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

    $_counts = $customers->split(2)->map(static fn (EloquentCollection $group): int => $group->count());
    assertType('EloquentCollection<int, EloquentCollection<int, Customer>>', $_filtered);

    $_values = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists)->values();
    assertType('Collection<int, int<0, max>>', $_counts);
    assertType('EloquentCollection<int, EloquentCollection<int, Customer>>', $_values);
}

/** `@extends EloquentCollection<int, CollectionGroupingModel>`: the chunks must not read as models. */
function subclass_without_templates(CollectionGroupingCollection $items): void
{
    $_chunks = $items->chunk(2);

    $_split = $items->split(2);
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_chunks);

    $_splitIn = $items->splitIn(2);
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_split);

    $_while = $items->chunkWhile(static fn (CollectionGroupingModel $m): bool => $m->exists);
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_splitIn);

    foreach ($items->chunk(2)->values() as $chunk) {
        $_count = $chunk->count();
        assertType('CollectionGroupingCollection', $chunk);
    }
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_while);
}

/** @param ChunkCustomerCollection<string, Customer> $customers */
function user_subclass_chunk(ChunkCustomerCollection $customers): void
{
    $_keep = $customers->chunk(3);

    $_reindex = $customers->chunk(3, false);
    assertType('EloquentCollection<int, ChunkCustomerCollection<string, Customer>>', $_keep);

    foreach ($customers->chunk(3) as $chunk) {
        foreach ($chunk as $customer) {
            $_id = $customer->getKey();
            assertType('Customer', $customer);
        }
    }
    assertType('EloquentCollection<int, ChunkCustomerCollection<int, Customer>>', $_reindex);
}

/**
 * A base collection stays one, also with models in it.
 *
 * @param Collection<int, Customer> $models
 */
function base_collection_chunk(Collection $models): void
{
    $_models = $models->chunk(2);

    $_split = $models->split(2);
    assertType('Collection<int, Collection<int, Customer>>', $_models);

    $_while = $models->chunkWhile(static fn (Customer $c): bool => $c->exists);
    assertType('Collection<int, Collection<int, Customer>>', $_split);
    assertType('Collection<int, Collection<int, Customer>>', $_while);
}

/** The chunks of a base subclass without templates must not read as models. */
function base_subclass_without_templates(ChunkCustomerList $list): void
{
    $_chunks = $list->chunk(2);

    $_split = $list->split(2);
    assertType('Collection<int, ChunkCustomerList>', $_chunks);

    $_splitIn = $list->splitIn(2);
    assertType('Collection<int, ChunkCustomerList>', $_split);

    $_while = $list->chunkWhile(static fn (Customer $c): bool => $c->exists);
    assertType('Collection<int, ChunkCustomerList>', $_splitIn);
    assertType('Collection<int, ChunkCustomerList>', $_while);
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
    $_total = $_bagChunks->total();
    assertType('ChunkBag<int, ChunkBag<int, string>>', $_bagChunks);

    $_chunks = $strings->chunk(2, false);
    assertType('Collection<int, Collection<int, string>>', $_chunks);
}
?>
