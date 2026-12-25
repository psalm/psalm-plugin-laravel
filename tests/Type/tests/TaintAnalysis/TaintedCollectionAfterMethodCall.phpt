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
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
