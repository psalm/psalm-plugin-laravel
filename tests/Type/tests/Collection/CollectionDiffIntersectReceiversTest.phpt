--FILE--
<?php declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/** Bare `Collection` types, as application code declares them. */
final class BareCollections
{
    public function __construct(
        private Collection $collection,
        private LazyCollection $lazy,
        private Enumerable $enumerable,
    ) {}

    public function compare(Collection $other): void
    {
        $_ = $this->collection->diff($other);
        $_ = $this->collection->intersect($other);
        $_ = $this->collection->diff($this->lazy);
        $_ = $this->lazy->diff($this->lazy);
        $_ = $this->lazy->intersect($other);
        $_ = $this->enumerable->diff($this->enumerable);
        $_ = $this->enumerable->intersect($other);
    }
}

/**
 * @param Collection<int, string> $collection
 * @param LazyCollection<int, string> $lazy
 * @param Enumerable<int, string> $enumerable
 * @param Collection<array-key, mixed>|Collection<int, string> $collections
 * @param Collection<int, string>|array<string, string> $collectionOrArray
 * @param Arrayable<int, string> $arrayable
 * @param Arrayable<string, string> $stringKeyed
 * @param Generator<int, string> $generator
 */
function compares_with_unions_and_arrayables(
    Collection $collection,
    LazyCollection $lazy,
    Enumerable $enumerable,
    Collection $collections,
    Collection|array $collectionOrArray,
    Arrayable $arrayable,
    Arrayable $stringKeyed,
    Generator $generator,
): void {
    $_ = $collection->diff($collections);
    $_ = $collection->intersect($collections);
    $_ = $collection->diff($collectionOrArray);
    $_ = $collection->intersect($collectionOrArray);
    $_ = $collection->diff($arrayable);
    $_ = $collection->intersect($stringKeyed);
    $_ = $collection->diff($generator);
    $_ = $lazy->diff($collections);
    $_ = $lazy->intersect($collectionOrArray);
    $_ = $enumerable->diff($collections);
    $_ = $enumerable->intersect($collectionOrArray);
}
?>
--EXPECTF--
