--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// Skip on Laravel < 12: Collection::chunk() gained $preserveKeys in 12.2.0, and this test calls chunk(3, false).
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.2.0');
--FILE--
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
    /** @psalm-check-type-exact $_chunks = Collection<int, EloquentCollection<int, Customer>&static> */

    $_while = $customers->chunkWhile(static fn (Customer $c): bool => $c->exists);
    /** @psalm-check-type-exact $_while = Collection<int, EloquentCollection<int, Customer>&static> */
}

/**
 * Psalm 6: the Eloquent Collection chunk() override does not reach user subclasses (vimeo/psalm#12158), and
 * Psalm 6 cannot evaluate the Support Collection stub's `TValue is Model` conditional that covers them on
 * Psalm 7, so Laravel's `static<int, static<...>>` and its InvalidTemplateParam stay.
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
InvalidTemplateParam on line %d: Extended template param TModel of ChunkCustomerCollection<int, ChunkCustomerCollection<string, App\Models\Customer>> expects type App\Models\Customer, type ChunkCustomerCollection<string, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of ChunkCustomerCollection<int, ChunkCustomerCollection<int, App\Models\Customer>> expects type App\Models\Customer, type ChunkCustomerCollection<int, App\Models\Customer> given
InvalidTemplateParam on line %d: Extended template param TModel of ChunkCustomerCollection<int, ChunkCustomerCollection<string, App\Models\Customer>> expects type App\Models\Customer, type ChunkCustomerCollection<string, App\Models\Customer> given
