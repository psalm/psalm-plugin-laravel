--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionAfterMethodCall;

use Illuminate\Http\Request;

/** A call does not clear the taint of the collection it is called on (vimeo/psalm#18448). */
function keptAfterEach(Request $request): void {
    $items = $request->collect('x');
    $items->each(fn (mixed $item): bool => $item !== null);
    \exec((string) $items->first());
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
