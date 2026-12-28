<?php declare(strict_types=1);

use Illuminate\Http\Request;
use function Psalm\Testing\assertType;

/** A rule that can't be read, or is nested too deep, never hides a key that Laravel may return. */
function shapes(Request $request, string $rule): void
{
    $_topLevel = $request->validate(['id' => 'required|integer', 'name' => $rule]);

    $_nested = $request->validate(['id' => 'required|integer', 'owner.name' => $rule]);
    assertType('array{id: int|numeric-string, name?: mixed}', $_topLevel);

    $_deep = $request->validate(['id' => 'required|integer', 'items.*.tags.*' => 'required|string']);
    assertType('array{id: int|numeric-string, owner?: mixed}', $_nested);

    // The rule of the parent stands: Laravel keeps string keys and a null parent
    $_wildcard = $request->validate(['titles' => 'required|array', 'titles.*' => $rule]);
    assertType('array{id: int|numeric-string, items?: mixed}', $_deep);

    $_nullable = $request->validate(['profile' => 'present|nullable|array', 'profile.name' => $rule]);
    assertType('array{titles: array<array-key, mixed>}', $_wildcard);

    // The client can send any other key
    $_clientKeys = $request->validate(['*' => 'string', 'label' => 'required|string']);
    assertType('array{profile: array<array-key, mixed>|null}', $_nullable);

    // An integer root used to crash the analysis
    $_numericRoot = $request->validate(['0.*' => 'string']);
    assertType('array{label: string, ...<array-key, mixed>}', $_clientKeys);

    $_escapedDot = $request->validate(['v1\.name' => $rule]);
    assertType('array<array-key, mixed>', $_numericRoot);
    assertType('array<array-key, mixed>', $_escapedDot);
}
?>
