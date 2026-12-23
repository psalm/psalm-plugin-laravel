<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

/**
 * collect() and `new Collection()` leave their template arguments open as Psalm type variables (`` `_0 ``),
 * so the narrowing handlers must read the types that reached a variable, including later push() calls.
 * `assertType()` also compares how a type prints, so an argument that is still open does not pass as any type.
 */
final class CollectionTypeVariableNarrowingTest
{
    public function filterOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->filter()->values();
        assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    public function filterOnNew(): void
    {
        $_filtered = (new Collection([null, 'guest']))->filter()->values();
        assertType('Collection<int, \'guest\'>', $_filtered);
    }

    public function filterSeesItemsPushedAfterConstruction(): void
    {
        $names = collect([null]);
        $names->push('guest');
        $_filtered = $names->filter()->values();
        assertType('Collection<int, \'guest\'>', $_filtered);
    }

    public function filterWithCallbackOnCollect(?int $id): void
    {
        $_filtered = collect([$id, 1])->filter(static fn (?int $value): bool => $value !== null)->values();
        assertType('Collection<int, int>', $_filtered);
    }

    public function whereNotNullOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->whereNotNull()->values();
        assertType('Collection<int, string>', $_filtered);
    }

    public function flattenOnCollect(): void
    {
        $_flat = collect([['guest'], ['admin']])->flatten(1);
        assertType('Collection<int, \'admin\'|\'guest\'>', $_flat);
    }

    public function collapseOnCollect(): void
    {
        $_flat = collect([collect(['guest'])])->collapse()->values();
        assertType('Collection<int, \'guest\'>', $_flat);
    }
}
?>
