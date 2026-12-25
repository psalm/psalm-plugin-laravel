--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/** A rule that can't be read, or is nested too deep, never hides a key that Laravel may return. */
function shapes(Request $request, string $rule): void
{
    $_topLevel = $request->validate(['id' => 'required|integer', 'name' => $rule]);
    /** @psalm-check-type-exact $_topLevel = array{id: int|numeric-string, name?: mixed} */

    $_nested = $request->validate(['id' => 'required|integer', 'owner.name' => $rule]);
    /** @psalm-check-type-exact $_nested = array{id: int|numeric-string, owner?: mixed} */

    $_deep = $request->validate(['id' => 'required|integer', 'items.*.tags.*' => 'required|string']);
    /** @psalm-check-type-exact $_deep = array{id: int|numeric-string, items?: mixed} */

    // The rule of the parent stands: Laravel keeps string keys and a null parent
    $_wildcard = $request->validate(['titles' => 'required|array', 'titles.*' => $rule]);
    /** @psalm-check-type-exact $_wildcard = array{titles: array<array-key, mixed>} */

    $_nullable = $request->validate(['profile' => 'present|nullable|array', 'profile.name' => $rule]);
    /** @psalm-check-type-exact $_nullable = array{profile: array<array-key, mixed>|null} */

    // The client can send any other key
    $_clientKeys = $request->validate(['*' => 'string', 'label' => 'required|string']);
    /** @psalm-check-type-exact $_clientKeys = array{label: string, ...<array-key, mixed>} */

    // An integer root used to crash the analysis
    $_numericRoot = $request->validate(['0.*' => 'string']);
    /** @psalm-check-type-exact $_numericRoot = array<array-key, mixed> */

    $_escapedDot = $request->validate(['v1\.name' => $rule]);
    /** @psalm-check-type-exact $_escapedDot = array<array-key, mixed> */
}
?>
--EXPECTF--
