<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * `pop($n)`, `shift($n)` and `shuffle()` build a list at runtime, so the result is keyed by
 * int whatever the source keys were; `concat()` appends with `push()`, so source keys are
 * discarded and appended items take int keys.
 */
final class CollectionRenumberingMethodsTest
{
    /** @param Collection<string, int> $items */
    public function popAndShift(Collection $items): void
    {
        $_one = $items->pop();
                                                       

        $_oneExplicit = $items->shift(1); \Psalm\Testing\assertType('int|null', $_one);
                                                               

        $_manyPop = $items->pop(3); \Psalm\Testing\assertType('int|null', $_oneExplicit);
                                                                       

        $_manyShift = $items->shift(2); \Psalm\Testing\assertType('Collection<int, int>', $_manyPop);
                                                                          \Psalm\Testing\assertType('Collection<int, int>', $_manyShift);
    }

    /** @param Collection<string, int> $items */
    public function shuffleRenumbers(Collection $items): void
    {
        $_shuffled = $items->shuffle();
                                                                         \Psalm\Testing\assertType('Collection<int, int>', $_shuffled);
    }

    /**
     * @param Collection<string, int> $items
     * @param list<string> $strings
     * @param array<string, float> $floats
     */
    public function concatKeepsKeyOrInt(Collection $items, array $strings, array $floats): void
    {
        $_concat = $items->concat($strings);
                                                                                    

        $_concatKeyed = $items->concat($floats); \Psalm\Testing\assertType('Collection<int|string, int|string>', $_concat);
                                                                                         \Psalm\Testing\assertType('Collection<int|string, float|int>', $_concatKeyed);
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollection(EloquentCollection $customers): void
    {
        $_one = $customers->shift();
                                                            

        $_many = $customers->pop(2); \Psalm\Testing\assertType('Customer|null', $_one);
                                                                                 

        $_shuffled = $customers->shuffle(); \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_many);
                                                                                      \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_shuffled);
    }
}
?>
