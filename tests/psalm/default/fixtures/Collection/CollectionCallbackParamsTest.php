<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/** @extends Collection<int, Customer> */
final class CallbackParamsSubclassList extends Collection {}

/**
 * Laravel hands `$this` to the callbacks of tap(), pipe() and the whenEmpty() family, and a plain
 * Collection chunk to chunkWhile(). Untyped closure params resolve to the receiver with its generics;
 * typed ones are checked against it. The whenEmpty() family returns the receiver unless a callback
 * returns non-null (`$callback(...) ?? $this`).
 *
 * `assertType()` cannot write `Collection<...>&static` here, `static` in it would be this class. Those types
 * are traced in a list, whose closing brace ends the type.
 */
final class CollectionCallbackParamsTest
{
    /** @param Collection<int, Customer> $customers */
    public function collection(Collection $customers): void
    {
        $customers->tap(function ($_c): void {
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, App\Models\Customer>&static}"
        });
        $customers->tap(fn (Collection $c): int => $c->count());

        $_count = $customers->pipe(fn ($c) => $c->count());
        assertType('int<0, max>', $_count);

        $customers->chunkWhile(function (Customer $_customer, int $_key, $chunk): bool {
            assertType('Collection<int, Customer>', $chunk);
            return $chunk->isNotEmpty();
        });

        $_n = $customers->whenEmpty(function ($_c, $_value): void {
            assertType('bool', $_value);
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\Collection<int, App\Models\Customer>&static}"
        })->count();
        $_n = $customers->whenNotEmpty(fn ($_c) => null)->count();
        $_n = $customers->unlessEmpty(fn ($c) => $c->push(new Customer()))->count();
        $_n = $customers->unlessNotEmpty(fn (Collection $c, bool $_value) => $c)->count();

        $result = $customers->whenNotEmpty(fn ($c): int => $c->count(), fn ($_c, $value): string => $value ? 'y' : 'n');
        if (!$result instanceof Collection) {
            assertType('\'n\'|\'y\'|int<0, max>', $result);
        }

        $maybe = $customers->whenEmpty(fn ($c): ?string => $c->isEmpty() ? null : 'x');
        if (!$maybe instanceof Collection) {
            assertType('\'x\'', $maybe);
        }
    }

    /** @param EloquentCollection<int, Customer> $customers */
    public function eloquentCollection(EloquentCollection $customers): void
    {
        $customers->tap(function ($_c): void {
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static}"
        });
        $customers->tap(fn (EloquentCollection $c): array => $c->modelKeys());

        $_keys = $customers->pipe(fn ($c) => $c->modelKeys());
        assertType('array<int, array-key>', $_keys);

        $customers->chunkWhile(function (Customer $_customer, int $_key, $chunk): bool {
            assertType('Collection<int, Customer>', $chunk);
            return $chunk->isNotEmpty();
        });

        $keys = $customers->whenEmpty(fn ($c) => $c->modelKeys());
        if (!$keys instanceof EloquentCollection) {
            assertType('array<int, array-key>', $keys);
        }
        $_n = $customers->whenNotEmpty(function ($_c): void {
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Database\Eloquent\Collection<int, App\Models\Customer>&static}"
        })->count();
        $_n = $customers->unlessEmpty(fn ($_c) => null)->count();
        $_n = $customers->unlessNotEmpty(fn ($_c) => null)->count();
    }

    /** @param LazyCollection<int, Customer> $customers */
    public function lazyCollection(LazyCollection $customers): void
    {
        $customers->tap(function ($_c): void {
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\LazyCollection<int, App\Models\Customer>&static}"
        });

        $_count = $customers->pipe(fn ($c) => $c->count());
        assertType('int', $_count);

        $_n = $customers->whenEmpty(function ($_c): void {
            $_w = [$_c];
            /** @psalm-trace $_w */ // error: Trace "$_w: list{Illuminate\Support\LazyCollection<int, App\Models\Customer>&static}"
        })->count();
        $_n = $customers->whenNotEmpty(fn ($_c) => null)->count();
        $_n = $customers->unlessEmpty(fn ($_c) => null)->count();
        $_n = $customers->unlessNotEmpty(fn ($_c) => null)->count();
    }

    /**
     * The callbacks receive the subclass, not the `Collection` its stub declares the methods on.
     * chunkWhile() is a Collection method, so its chunk is typed too.
     */
    public function subclass(CallbackParamsSubclassList $customers): void
    {
        $customers->tap(function ($_c): void {
            assertType('CallbackParamsSubclassList', $_c);
        });
        $customers->tap(fn (CallbackParamsSubclassList $c): int => $c->count());

        $_count = $customers->pipe(fn ($c) => $c->count());
        assertType('int<0, max>', $_count);

        $customers->whenEmpty(function ($_c): void {
            assertType('CallbackParamsSubclassList', $_c);
        });
        $customers->whenNotEmpty(function ($_c): void {
            assertType('CallbackParamsSubclassList', $_c);
        });

        $customers->chunkWhile(function (Customer $_customer, int $_key, $chunk): bool {
            assertType('Collection<int, Customer>', $chunk);
            return $chunk->isNotEmpty();
        });
    }

    /**
     * Non-closure callables are not arity-adapted by Psalm, so a one-parameter callable must match the stub as-is.
     *
     * @param Collection<int, Customer> $customers
     * @param callable(Collection<int, Customer>): void $void
     * @param callable(Collection<int, Customer>): int $int
     * @param EloquentCollection<int, Customer> $eloquent
     * @param callable(EloquentCollection<int, Customer>): void $eloquentCallback
     * @param LazyCollection<int, Customer> $lazy
     * @param callable(LazyCollection<int, Customer>): void $lazyCallback
     */
    public function singleParameterCallables(
        Collection $customers,
        callable $void,
        callable $int,
        EloquentCollection $eloquent,
        callable $eloquentCallback,
        LazyCollection $lazy,
        callable $lazyCallback,
    ): void {
        $_n = $customers->whenEmpty($void)->count();
        $_n = $customers->whenNotEmpty($void, $void)->count();
        $_n = $customers->unlessEmpty([$this, 'handle'])->count();
        $_n = $customers->unlessNotEmpty($this->handle(...))->count();

        $result = $customers->whenEmpty($int);
        if (!$result instanceof Collection) {
            assertType('int', $result);
        }

        $_n = $eloquent->whenEmpty($eloquentCallback)->count();
        $_n = $lazy->whenNotEmpty($lazyCallback)->count();
    }

    /** @param Collection<int, Customer> $_customers */
    public function handle(Collection $_customers): void {}

    /** @param Collection<int, Customer> $customers */
    public function wrongShapesStayReported(Collection $customers): void
    {
        $customers->tap(fn (Customer $_c): int => 1); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::tap expects callable[impure](Illuminate\Support\Collection<int, App\Models\Customer>&static):mixed, but Closure[pure](App\Models\Customer):1 provided"
        $customers->whenEmpty(fn ($_c, $_value, int $_extra) => 1); // error: InvalidScalarArgument "Argument 1 of Illuminate\Support\Collection::whenEmpty expects callable[impure](Illuminate\Support\Collection<int, App\Models\Customer>&static):(1|null)|callable[impure](Illuminate\Support\Collection<int, App\Models\Customer>&static, bool):(1|null), but Closure[pure](Illuminate\Support\Collection<int, App\Models\Customer>&static, bool, int):1 provided"
        $customers->whenEmpty(fn ($_c, array $value): int => \count($value)); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::whenEmpty expects callable[impure](Illuminate\Support\Collection<int, App\Models\Customer>&static):(int<0, max>|null)|callable[impure](Illuminate\Support\Collection<int, App\Models\Customer>&static, bool):(int<0, max>|null), but Closure[pure](Illuminate\Support\Collection<int, App\Models\Customer>&static, array<array-key, mixed>):int<0, max> provided"
    }
}
?>
