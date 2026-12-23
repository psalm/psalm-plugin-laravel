<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/**
 * Psalm drops Laravel's reflected `max()`/`min()` conditional, which left both `mixed`.
 * The stubs restate it with `is null` and `is string` first:
 *  - no callback: `TValue|null`
 *  - callable: `TMaxResult|null`
 *  - string column: `mixed` (stays untyped for plain collections)
 * The Eloquent aggregate handler still narrows a known model column.
 */
final class CollectionMaxMinTest
{
    /** @param Collection<int, int> $items */
    public function collection(Collection $items): void
    {
        $_max = $items->max();
                                                       

        $_min = $items->min(); \Psalm\Testing\assertType('int|null', $_max);
                                                       

        $_maxFn = $items->max(static fn (int $i): float => (float) $i); \Psalm\Testing\assertType('int|null', $_min);
                                                           

        $_minFn = $items->min(static fn (int $i): string => (string) $i); \Psalm\Testing\assertType('float|null', $_maxFn);
                                                                        

        $_column = $items->max('column'); \Psalm\Testing\assertType('decimal-int-string|null', $_minFn);
                                                        \Psalm\Testing\assertType('mixed', $_column);
    }

    /** @param LazyCollection<int, int> $items */
    public function lazyCollection(LazyCollection $items): void
    {
        $_max = $items->max();
                                                       

        $_minFn = $items->min(static fn (int $i): int => $i); \Psalm\Testing\assertType('int|null', $_max);
                                                          \Psalm\Testing\assertType('int|null', $_minFn);
    }

    /** @param Enumerable<int, int> $items */
    public function enumerable(Enumerable $items): void
    {
        $_max = $items->max();
                                                       

        $_minFn = $items->min(static fn (int $i): int => $i); \Psalm\Testing\assertType('int|null', $_max);
                                                          \Psalm\Testing\assertType('int|null', $_minFn);
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollection(EloquentCollection $customers): void
    {
        $_first = $customers->max();
                                                              

        $_id = $customers->max('id'); \Psalm\Testing\assertType('Customer|null', $_first);
                                                          \Psalm\Testing\assertType('string|null', $_id);
    }
}
?>
