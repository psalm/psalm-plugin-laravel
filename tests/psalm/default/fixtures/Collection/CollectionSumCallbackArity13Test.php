<?php
// psalm-tester: requires laravel/framework >=13.0.0
declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

/** @extends Collection<string, int> */
final class ArityInts extends Collection {}

function subclass_sum_callback_receives_key_on_13(ArityInts $items): void
{
    $_sum = $items->sum(fn (int $item, string $key): bool => $item > \strlen($key));
    assertType('int', $_sum);
}

/**
 * Laravel 13.2.0 made sum() pass the key as a second callback argument
 * (`$callback($item, $key)`); stubs/13/ declares it, 12.x calls with the item only.
 *
 * @param Collection<string, int> $items
 */
function sum_callback_receives_key_on_13(Collection $items): void
{
    $_sum = $items->sum(fn (int $item, string $key): int => $item + \strlen($key));
    assertType('int', $_sum);

    $items->sum(function ($item, $key) {
        assertType('int', $item);
        assertType('string', $key);
        return $item + \strlen($key);
    });
}

/**
 * @param Enumerable<string, int> $items
 */
function enumerable_sum_callback_receives_key_on_13(Enumerable $items): void
{
    $items->sum(function ($item, $key) {
        assertType('int', $item);
        assertType('string', $key);
        return $item + \strlen($key);
    });
}

/**
 * @param LazyCollection<string, int> $items
 */
function lazy_sum_callback_receives_key_on_13(LazyCollection $items): void
{
    $_sum = $items->sum(fn (int $item, string $key): int => $item + \strlen($key));
    assertType('int', $_sum);
}
?>
