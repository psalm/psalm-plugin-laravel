<?php declare(strict_types=1);

use Illuminate\Support\Collection;

/**
 * collect() and `new Collection()` leave their template arguments open as Psalm type variables (`` `_0 ``),
 * so the narrowing handlers must read the types that reached a variable, including later push() calls.
 * Traces instead of assertType(), which resolves a type variable first: an argument that is still open would pass.
 * The list around the value ends the type in the message.
 */
final class CollectionTypeVariableNarrowingTest
{
    public function filterOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->filter()->values();
        $_w = [$_filtered];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, non-falsy-string>}"
    }

    public function filterOnNew(): void
    {
        $_filtered = (new Collection([null, 'guest']))->filter()->values();
        $_w = [$_filtered];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, 'guest'>}"
    }

    public function filterSeesItemsPushedAfterConstruction(): void
    {
        $names = collect([null]);
        $names->push('guest');
        $_filtered = $names->filter()->values();
        $_w = [$_filtered];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, 'guest'>}"
    }

    public function filterWithCallbackOnCollect(?int $id): void
    {
        $_filtered = collect([$id, 1])->filter(static fn (?int $value): bool => $value !== null)->values();
        $_w = [$_filtered];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, int>}"
    }

    public function whereNotNullOnCollect(?string $name): void
    {
        $_filtered = collect([$name, 'guest'])->whereNotNull()->values();
        $_w = [$_filtered];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, string>}"
    }

    public function flattenOnCollect(): void
    {
        $_flat = collect([['guest'], ['admin']])->flatten(1);
        $_w = [$_flat];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, 'admin'|'guest'>}"
    }

    public function collapseOnCollect(): void
    {
        $_flat = collect([collect(['guest'])])->collapse()->values();
        $_w = [$_flat];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, 'guest'>}"
    }
}
?>
