--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionFlowsPerCallsite;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** @psalm-taint-source input */
function userInput(): string { return ''; }

/**
 * A callback that sanitizes, and collections next to a tainted one: only the controls report. Every silent case has a
 * sink of its own.
 *
 * @psalm-taint-sink html $value
 */
function sinkEscaped(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkEscapedControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkReceiver(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkReceiverControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkArgument(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkArgumentControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackArgument(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackArgumentControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackResult(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCallbackResultControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedCollect(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedCollectControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedMake(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedMakeControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedNew(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkCreatedNewControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkOtherKey(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkOtherKeyControl(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkPredicate(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkPredicateControl(mixed $value): void { echo \gettype($value); }

function escaped(Request $request): void {
    sinkEscaped($request->collect('x')->map(fn (mixed $item): string => e((string) $item))->first());
    sinkEscapedControl($request->collect('x')->map(fn (mixed $item): string => \trim((string) $item))->first());
}

/** `($this) -> return` */
function receiver(Request $request): void {
    sinkReceiverControl($request->collect('x')->filter()->first());
    sinkReceiver(collect(['a'])->filter()->first());
}

/** `($values) -> return` */
function argument(): void {
    sinkArgumentControl(collect(['a'])->push(userInput())->last());
    sinkArgument(collect(['a'])->push('b')->last());
}

/** `($this) -> $callback()` */
function callbackArgument(Request $request): void {
    $request->collect('x')->each(function (mixed $item): void { sinkCallbackArgumentControl($item); });
    collect(['a'])->each(function (string $item): void { sinkCallbackArgument($item); });
}

/** A callback that only tests the items */
function predicate(): void {
    collect([userInput()])->contains(function (string $item): bool { sinkPredicateControl($item); return true; });
    collect(['a'])->contains(function (string $item): bool { sinkPredicate($item); return true; });
}

/** `($callback()) -> return` */
function callbackResult(): void {
    sinkCallbackResultControl(collect(['a'])->map(fn (): string => userInput())->first());
    sinkCallbackResult(collect(['a'])->map(fn (string $item): string => $item . 'b')->first());
}

/** `($value) -> return` of `collect()`, `make()` and the constructor */
function created(): void {
    sinkCreatedCollectControl(collect([userInput()]));
    sinkCreatedCollect(collect(['a']));
    sinkCreatedMakeControl(Collection::make([userInput()]));
    sinkCreatedMake(Collection::make(['a']));
    sinkCreatedNewControl(new Collection([userInput()]));
    sinkCreatedNew(new Collection(['a']));
}

/** Methods that keep the keys of the items keep literal keys apart. */
function otherKey(): void {
    $chunk = collect(['a' => userInput(), 'b' => 'text'])->filter()->chunk(2)->first()?->all() ?? [];
    sinkOtherKeyControl($chunk['a'] ?? null);
    sinkOtherKey($chunk['b'] ?? null);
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
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
