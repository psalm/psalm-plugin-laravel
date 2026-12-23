<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TModel of Customer
 * @extends EloquentCollection<TKey, TModel>
 */
final class ChunkCustomerCollection extends EloquentCollection {}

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
                                                                                                

    $_while = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists); \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, Customer>>', $_chunks);
                                                                                                \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, Customer>>', $_while);
}

/** @param ChunkCustomerCollection<string, Customer> $customers */
function user_subclass_chunk(ChunkCustomerCollection $customers): void
{
    $_keep = $customers->chunk(3);
                                                                                                      

    $_reindex = $customers->chunk(3, false); \Psalm\Testing\assertType('Collection<int, ChunkCustomerCollection<string, Customer>>', $_keep);
                                                                                                      

    foreach ($customers->chunk(3) as $chunk) {
        foreach ($chunk as $customer) {
                                                               
            $_id = $customer->getKey(); \Psalm\Testing\assertType('Customer', $customer);
        }
    } \Psalm\Testing\assertType('Collection<int, ChunkCustomerCollection<int, Customer>>', $_reindex);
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
                                                                                     
    $_total = $_bagChunks->total(); \Psalm\Testing\assertType('ChunkBag<int, ChunkBag<int, string>>', $_bagChunks);

    $_chunks = $strings->chunk(2, false);
                                                                                       \Psalm\Testing\assertType('Collection<int, Collection<int, string>>', $_chunks);
}
?>
