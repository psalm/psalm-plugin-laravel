--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Regression guard (#1979): a `(string)` cast wrapped directly around the
 * request read must keep the validation rule's taint escape, exactly like the
 * uncast `echo $request->input('key')` does. The cast is the usual way to
 * satisfy strict typing on a `mixed` read, so losing the escape there is a
 * false positive on idiomatic code.
 */
function renderCastValidated(Request $request): void {
    $request->validate([
        'id' => 'required|uuid',
        'count' => 'required|integer',
        'kind' => 'required|in:a,b',
    ]);

    echo (string) $request->input('id');
    echo (string) $request->input('count');
    echo (string) $request->input('kind');
}
?>
--EXPECTF--
