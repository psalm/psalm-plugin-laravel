--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionFlowLimits;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** @psalm-taint-source input */
function userInput(): string { return ''; }

/**
 * The accepted gaps of CollectionTaintFlowHandler.
 *
 * @psalm-taint-sink html $value
 */
function sinkGetOtherKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkPluckOtherKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkImplodeEscaped(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkReduceEscaped(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkSharedClosure(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkMissed(mixed $value): void { echo \gettype($value); }

/** False positive: a lookup by key returns what any key holds. */
function getOtherKey(): void {
    sinkGetOtherKey(collect(['a' => userInput(), 'b' => 'text'])->get('b'));
}

/** False positive, as above. */
function pluckOtherKey(): void {
    sinkPluckOtherKey(collect([['a' => userInput(), 'b' => 'text']])->pluck('b')->first());
}

/** False positive: a flow into a callback reaches all its parameters, the key too. */
function callbackKey(): void {
    collect(['k' => userInput()])->each(function (string $item, string $key): void {
        sinkCallbackKey($key);
        echo \strlen($item);
    });
}

/** False positive: `implode()` returns the items, or what a callback makes of them, and the flow is that of the items. */
function implodeEscaped(): void {
    sinkImplodeEscaped(collect([userInput()])->implode(fn (string $item): string => e($item), ','));
}

/** False positive: both parameters of a `reduce()` callback get the items. */
function reduceEscaped(): void {
    sinkReduceEscaped(collect([userInput()])->reduce(fn (string $html, string $name): string => $html . e($name), ''));
}

/** False positive: a closure given to several collections has one parameter and one result for all of them. */
function sharedClosure(): void {
    $label = fn (string $item): string => $item . '.';
    echo collect([userInput()])->map($label)->count();
    sinkSharedClosure(collect(['a'])->map($label)->first());
}

/** The control: the sink of the cases below works. */
function missedControl(): void {
    sinkMissed(collect([userInput()])->first());
}

/** Missed: the assertion of `isNotEmpty()` replaces the result of `first()` (vimeo/psalm#18447). */
function lookupAfterIsNotEmpty(Request $request): void {
    $items = $request->collect('x');
    if ($items->isNotEmpty()) {
        sinkMissed($items->first());
    }
}

/**
 * Missed: as above, after an early return.
 *
 * @todo-by https://github.com/vimeo/psalm/issues/18447 expect TaintedHtml here and in lookupAfterIsNotEmpty()
 */
function lookupAfterEarlyReturn(Request $request): void {
    $items = $request->collect('x');
    if ($items->isEmpty()) {
        return;
    }
    sinkMissed($items->first());
}

/** Missed: a write into a collection held in a variable (#2617). */
function writtenInPlace(): void {
    /** @var Collection<int, string> $items */
    $items = new Collection();
    $items->push(userInput());
    sinkMissed($items->first());
}

/** Missed: the callback of `contains()`, which would slow down the analysis of loops. */
function containsCallback(): void {
    collect([userInput()])->contains(function (string $item): bool {
        sinkMissed($item);

        return true;
    });
}

/** Missed: `when()` and `unless()`. */
function conditional(): void {
    sinkMissed(collect([userInput()])->when(true, fn (Collection $items): Collection => $items->filter())->first());
}

/** Missed: `times()`. */
function times(): void {
    sinkMissed(Collection::times(2, fn (): string => userInput())->first());
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
