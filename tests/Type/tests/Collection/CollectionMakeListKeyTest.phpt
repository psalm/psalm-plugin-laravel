--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The `int<0, max>` key of a list widens to the declared `int`
 * (https://github.com/psalm/psalm-plugin-laravel/issues/1766).
 */
final class CollectionMakeListKeyTest
{
    /**
     * @param list<string> $names
     * @return Collection<int, string>
     */
    public function collection(array $names): Collection
    {
        return Collection::make($names);
    }

    /**
     * @param list<string> $names
     * @return LazyCollection<int, string>
     */
    public function lazyCollection(array $names): LazyCollection
    {
        return LazyCollection::make($names);
    }

    /**
     * @param list<string> $names
     * @return Collection<string, string>
     * @psalm-suppress InvalidReturnType the return statement below is the subject
     */
    public function otherKeyIsStillReported(array $names): Collection
    {
        return Collection::make($names);
    }
}
?>
--EXPECTF--
InvalidReturnStatement on line %d: The inferred type 'Illuminate\Support\Collection<int<0, max>, string>' does not match the declared return type 'Illuminate\Support\Collection<string, string>' for CollectionMakeListKeyTest::otherKeyIsStillReported
