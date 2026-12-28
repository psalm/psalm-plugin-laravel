<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use function Psalm\Testing\assertType;

final class ItemsRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['items' => 'required|array', 'items.*.id' => 'required|integer'];
    }
}

/** The validated output has the listed keys only, the request has whatever the client sent. */
function validated_and_raw(ItemsRequest $request): void
{
    $_validated = $request->validated();

    $_input = $request->input('items');
    assertType('array{items: list<array{id: int|numeric-string}>}', $_validated);

    $_property = $request->items;
    assertType('list<array{id: int|numeric-string, ...<array-key, mixed>}>', $_input);
    assertType('list<array{id: int|numeric-string, ...<array-key, mixed>}>', $_property);
}

/** A child that gets no type of its own leaves the element open instead of missing from it. */
function untyped_children(Request $request, string $rule): void
{
    $_nested = $request->validate(['items.*.id' => 'required|integer', 'items.*.owner.name' => 'required|string']);

    $_deep = $request->validate(['items.*.id' => 'required|integer', 'items.*.tags.*' => 'required|string']);
    assertType('array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_nested);

    $_unreadable = $request->validate(['items.*.id' => 'required|integer', 'items.*.type' => $rule]);
    assertType('array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_deep);

    $_onlyNested = $request->validate(['id' => 'required|integer', 'items.*.owner.name' => 'required|string']);
    assertType('array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_unreadable);
    assertType('array{id: int|numeric-string, items?: mixed}', $_onlyNested);
}
?>
