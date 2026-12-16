--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;

/**
 * collect() and `new Collection()` leave their template arguments open as Psalm type variables (`` `_0 ``),
 * so the narrowing handlers must read the types that reached a variable, including later push() calls.
 * Traces instead of @psalm-check-type-exact: a type variable passes that check against any type.
 */
final class CollectionTypeVariableNarrowingTest
{
    public function filterOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->filter()->values();
        /** @psalm-trace $_filtered */
    }

    public function filterOnNew(): void
    {
        $_filtered = (new Collection([null, 'guest']))->filter()->values();
        /** @psalm-trace $_filtered */
    }

    public function filterSeesItemsPushedAfterConstruction(): void
    {
        $names = collect([null]);
        $names->push('guest');
        $_filtered = $names->filter()->values();
        /** @psalm-trace $_filtered */
    }

    public function filterWithCallbackOnCollect(?int $id): void
    {
        $_filtered = collect([$id, 1])->filter(static fn (?int $value): bool => $value !== null)->values();
        /** @psalm-trace $_filtered */
    }

    public function whereNotNullOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->whereNotNull()->values();
        /** @psalm-trace $_filtered */
    }

    public function flattenOnCollect(): void
    {
        $_flat = collect([['guest'], ['admin']])->flatten(1);
        /** @psalm-trace $_flat */
    }

    public function collapseOnCollect(): void
    {
        $_flat = collect([collect(['guest'])])->collapse()->values();
        /** @psalm-trace $_flat */
    }
}
?>
--EXPECTF--
Trace on line %d: $_filtered: Illuminate\Support\Collection<int, non-falsy-string>
Trace on line %d: $_filtered: Illuminate\Support\Collection<int, 'guest'>
Trace on line %d: $_filtered: Illuminate\Support\Collection<int, 'guest'>
Trace on line %d: $_filtered: Illuminate\Support\Collection<int, int>
Trace on line %d: $_filtered: Illuminate\Support\Collection<int, string>
Trace on line %d: $_flat: Illuminate\Support\Collection<int, 'admin'|'guest'>
Trace on line %d: $_flat: Illuminate\Support\Collection<int, 'guest'>
