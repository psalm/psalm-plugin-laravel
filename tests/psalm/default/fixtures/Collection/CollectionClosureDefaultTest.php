<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/**
 * Laravel declares one default template as `TDefault|(\Closure(): TDefault)`, so passing a Closure
 * binds the template to the Closure itself and the result type contains `Closure(): T`.
 * `last()`, `pull()`, `value()` and `get()` (`value()` is mixed either way, so it is not pinned here) use the same conditional split as `first()`:
 * a Closure default contributes what it returns (plus `TValue`, since the closure only runs when
 * nothing matches), any other default contributes itself.
 */
final class CollectionClosureDefaultTest
{
    /** @param Collection<int, int> $items */
    public function first(Collection $items): void
    {
        $_scalar = $items->first(null, 'none');
                                                            

        $_closure = $items->first(null, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_scalar);
                                                             

        $_filtered = $items->first(static fn (int $i): bool => $i > 1, static fn (): null => null); \Psalm\Testing\assertType('\'none\'|int', $_closure);
                                                             \Psalm\Testing\assertType('int|null', $_filtered);
    }

    /** @param Collection<string, int> $items */
    public function get(Collection $items): void
    {
        $_scalar = $items->get('a', 'none');
                                                            

        $_closure = $items->get('a', static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_scalar);
                                                              \Psalm\Testing\assertType('\'none\'|int', $_closure);
    }

    /** @param Collection<int, int> $items */
    public function last(Collection $items): void
    {
        $_noDefault = $items->last();
                                                             

        $_scalar = $items->last(null, 'none'); \Psalm\Testing\assertType('int|null', $_noDefault);
                                                            

        $_closure = $items->last(null, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_scalar);
                                                             

        $_filtered = $items->last(static fn (int $i): bool => $i > 1, static fn (): null => null); \Psalm\Testing\assertType('\'none\'|int', $_closure);
                                                             \Psalm\Testing\assertType('int|null', $_filtered);
    }

    /** @param Collection<string, int> $items */
    public function pull(Collection $items): void
    {
        $_scalar = $items->pull('a', 'none');
                                                            

        $_closure = $items->pull('a', static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_scalar);
                                                              \Psalm\Testing\assertType('\'none\'|int', $_closure);
    }

    /**
     * @param LazyCollection<int, int> $lazy
     * @param Enumerable<int, int> $enumerable
     */
    public function lazyAndEnumerableGet(LazyCollection $lazy, Enumerable $enumerable): void
    {
        $_lazyScalar = $lazy->get(1, 'none');
                                                                

        $_lazyClosure = $lazy->get(1, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_lazyScalar);
                                                                 

        // A null key returns null early; the default is never evaluated.
        $_lazyNullKey = $lazy->get(null, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|int', $_lazyClosure);
                                                           

        $_enumerableClosure = $enumerable->get(1, static fn (): string => 'none'); \Psalm\Testing\assertType('null', $_lazyNullKey);
                                                                        \Psalm\Testing\assertType('\'none\'|int', $_enumerableClosure);
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollection(EloquentCollection $customers): void
    {
        $_first = $customers->first(null, static fn (): string => 'none');
                                                                

        $_last = $customers->last(null, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|Customer', $_first);
                                                               

        $_pull = $customers->pull(0, static fn (): string => 'none'); \Psalm\Testing\assertType('\'none\'|Customer', $_last);
                                                                \Psalm\Testing\assertType('\'none\'|Customer', $_pull);
    }
}
?>
