<?php declare(strict_types=1);

/**
 * An explicit key inside a nested condition breaks the source-order-is-parameter-position mapping,
 * because a key collision replaces an element in place and leaves the literal one element shorter:
 * `['name', 0.5 => $column]` is really `[$column]` (0.5 casts to the int key 0), so array_values()
 * puts the source-ordinal-1 element at ordinal 0 — the raw column. recordNestedConditionPositions
 * therefore records nothing once any inner element carries a key, and the sink stands.
 *
 * Found in review of #1300; Psalm reports the colliding float key as InvalidArrayOffset, but the
 * issue says nothing of the taint flow, so it is suppressed to keep the TaintedSql the test asserts.
 *
 * @psalm-suppress TooFewArguments, InvalidArrayOffset
 */
function unsafeNestedConditionCollidingFloatKey(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $column = (string) $request->input('column');

    $builder->whereNot([['name', 0.5 => $column]]); // error: TaintedSql "Detected tainted SQL"
}

/**
 * The string-literal variant of the same collision. Psalm does emit DuplicateArrayKey here, so this
 * shape is only reachable in a project that suppresses it — pinned anyway, since the bail covers
 * both and a narrower fix would not. #1300
 *
 * @psalm-suppress TooFewArguments, DuplicateArrayKey
 */
function unsafeNestedConditionDuplicateStringKey(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $column = (string) $request->input('column');

    $builder->orWhereNot([['k' => 'name', 'k' => $column]]); // error: TaintedSql "Detected tainted SQL"
}
?>
