--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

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
    /** @psalm-check-type-exact $_validated = array{items: list<array{id: int|numeric-string}>} */

    $_input = $request->input('items');
    /** @psalm-check-type-exact $_input = list<array{id: int|numeric-string, ...<array-key, mixed>}> */

    $_property = $request->items;
    /** @psalm-check-type-exact $_property = list<array{id: int|numeric-string, ...<array-key, mixed>}> */
}

/** A child that gets no type of its own leaves the element open instead of missing from it. */
function untyped_children(Request $request, string $rule): void
{
    $_nested = $request->validate(['items.*.id' => 'required|integer', 'items.*.owner.name' => 'required|string']);
    /** @psalm-check-type-exact $_nested = array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    $_deep = $request->validate(['items.*.id' => 'required|integer', 'items.*.tags.*' => 'required|string']);
    /** @psalm-check-type-exact $_deep = array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    $_unreadable = $request->validate(['items.*.id' => 'required|integer', 'items.*.type' => $rule]);
    /** @psalm-check-type-exact $_unreadable = array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    $_onlyNested = $request->validate(['id' => 'required|integer', 'items.*.owner.name' => 'required|string']);
    /** @psalm-check-type-exact $_onlyNested = array{id: int|numeric-string, items?: mixed} */
}
?>
--EXPECTF--
