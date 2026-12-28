--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionFlowLimits;

use Illuminate\Http\Request;

/** @psalm-taint-source input */
function userInput(): string { return ''; }

/**
 * The accepted gaps of CollectionTaintFlowHandler.
 *
 * @psalm-taint-sink html $value
 */
function sinkOtherKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkMissed(mixed $value): void { echo \gettype($value); }

/** False positive: a lookup by key returns what any key holds. */
function getOtherKey(): void {
    sinkOtherKey(collect(['a' => userInput(), 'b' => 'text'])->get('b'));
}

/** False positive: a callback gets the items as every parameter, the key too. */
function callbackKey(): void {
    collect(['k' => userInput()])->each(function (string $item, string $key): void {
        sinkCallbackKey($key);
        echo \strlen($item);
    });
}

/** Missed: a write into a collection held in a variable (#2617). */
function writtenInPlace(): void {
    $items = collect(['a']);
    $items->push(userInput());
    sinkMissed($items->first());
}

/** Missed: a callback that only tests the items. */
function predicate(Request $request): void {
    $request->collect('x')->filter(function (mixed $item): bool { sinkMissed($item); return true; });
}

/** Missed: a method that is not in the table. */
function flatMapped(): void {
    sinkMissed(collect([1])->flatMap(fn (): array => [userInput()])->first());
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
