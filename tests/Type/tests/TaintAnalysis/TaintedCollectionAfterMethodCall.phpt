--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionAfterMethodCall;

use Illuminate\Http\Request;

/** A call whose result is not used must not clear the collection it is called on (vimeo/psalm#18448). */
function keptAfterEach(Request $request): void {
    $items = $request->collect('x');
    $items->each(fn (mixed $item): bool => $item !== null);
    \exec((string) $items->first());
}

/** The result of the call is clean, the collection is not. */
function keptAfterAssignedCall(Request $request): void {
    $items = $request->collect('x');
    $labels = $items->map(fn (mixed $item): string => \gettype($item));
    \exec($items->implode(','));
    echo $labels->implode(',');
}

/** A string cast calls `__toString()` without the hook of a method call. */
function keptAfterCast(Request $request): void {
    $items = $request->collect('x');
    echo \strlen((string) $items);
    \exec((string) $items);
}

function keptAfterInterpolation(Request $request): void {
    $items = $request->collect('x');
    echo \strlen("ids: $items");
    \exec((string) $items->first());
}

/** @param \Illuminate\Support\Enumerable<array-key, mixed> $items */
function enumerableKeptAfterCast(\Illuminate\Support\Enumerable $items): void {
    echo \strlen((string) $items);
    \exec((string) $items);
}

function enumerableCaller(Request $request): void {
    enumerableKeptAfterCast($request->collect('x'));
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
