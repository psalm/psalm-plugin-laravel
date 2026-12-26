--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Laravel returns the whole value of a key with nested rules, unlisted keys included, unless the key has a plain
 * `array` or `list` rule. Whatever is below a key returned whole is returned whole too.
 */
final class RequiredParentRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required', 'profile.id' => 'required|integer'];
    }
}

final class ArrayParentRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required|array', 'profile.id' => 'required|integer'];
    }
}

final class UnreadableParentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['profile' => Rule::array(), 'profile.id' => 'required|integer'];
    }
}

function unreadableParent(UnreadableParentRequest $request): void
{
    // Nothing but the unreadable rule is selected: the stub's type stays
    $_safeParent = $request->safe(['profile']);
    /** @psalm-check-type-exact $_safeParent = array<string, mixed> */

    $_safeChild = $request->safe(['profile.id']);
    /** @psalm-check-type-exact $_safeChild = array{profile: array{id: int|numeric-string}} */

    $_safeBoth = $request->safe(['profile', 'profile.id']);
    /** @psalm-check-type-exact $_safeBoth = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
}

final class OpenMapRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->extra(), 'profile' => Rule::array(), 'profile.id' => 'required|integer', 'name' => 'required|string'];
    }

    /** @return array<string, string> */
    private function extra(): array
    {
        return [];
    }
}

/** An unreadable entry doesn't make up for a key the open rule map may validate. */
function unreadableInOpenMap(OpenMapRequest $request): void
{
    $_safe = $request->safe(['profile', 'name']);
    /** @psalm-check-type-exact $_safe = array{name: string, ...<array-key, mixed>} */
}

final class WildcardRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['lines' => 'required', 'lines.*.id' => 'required|integer'];
    }
}

function formRequest(RequiredParentRequest $open, ArrayParentRequest $closed, WildcardRequest $lines): void
{
    $_open = $open->validated();
    /** @psalm-check-type-exact $_open = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
    $_note = $open->validated()['profile']['note'] ?? null;

    $_closed = $closed->validated();
    /** @psalm-check-type-exact $_closed = array{profile: array{id: int|numeric-string}} */

    $_lines = $lines->validated();
    /** @psalm-check-type-exact $_lines = array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    // Only the requested keys are selected, so the parent's value isn't
    $_safeChild = $open->safe(['profile.id']);
    /** @psalm-check-type-exact $_safeChild = array{profile: array{id: int|numeric-string}} */

    $_safeParent = $open->safe(['profile', 'profile.id']);
    /** @psalm-check-type-exact $_safeParent = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
}

function parentRules(Request $request, string $rule): void
{
    $_required = $request->validate(['profile' => 'required', 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_required = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
    $_note = $_required['profile']['note'] ?? null;

    $_nullable = $request->validate(['profile' => 'nullable', 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_nullable = array{profile?: array{id: int|numeric-string, ...<array-key, mixed>}} */

    // A parameterised `array:` is not the plain `array` rule
    $_keys = $request->validate(['profile' => 'required|array:id,note', 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_keys = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */

    $_array = $request->validate(['profile' => 'required|array', 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_array = array{profile: array{id: int|numeric-string}} */

    $_list = $request->validate(['profile' => ['required', 'list'], 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_list = array{profile: array{id: int|numeric-string}} */

    $_none = $request->validate(['profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_none = array{profile: array{id: int|numeric-string}} */

    $_unreadable = $request->validate(['profile' => $rule, 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_unreadable = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
    $_id = $_unreadable['profile']['id'];

    $_nestedUnreadable = $request->validate(['a.b' => $rule, 'a.b.c' => 'required|string']);
    /** @psalm-check-type-exact $_nestedUnreadable = array{a: array{b: array{c: string, ...<array-key, mixed>}}} */

    $_unreadableAncestor = $request->validate(['data' => $rule, 'data.items.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_unreadableAncestor = array{data: array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>, ...<array-key, mixed>}} */

    // Not read statically, so left open although Laravel stringifies it to `array`
    $_object = $request->validate(['profile' => Rule::array(), 'profile.id' => 'required|integer']);
    /** @psalm-check-type-exact $_object = array{profile: array{id: int|numeric-string, ...<array-key, mixed>}} */
}

final class NestedRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['a' => 'required', 'a.b' => 'required|array', 'a.b.c' => 'required|string'];
    }
}

final class NestedUnreadableRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['a' => Rule::array(), 'a.b' => Rule::array(), 'a.b.c' => 'required|string'];
    }
}

/** An ancestor that isn't selected by safe() still opens the selected key below it. */
function selectedBelowAncestor(NestedRequest $readable, NestedUnreadableRequest $unreadable): void
{
    $_readable = $readable->safe(['a.b', 'a.b.c']);
    /** @psalm-check-type-exact $_readable = array{a: array{b: array{c: string, ...<array-key, mixed>}}} */
    $_note = $_readable['a']['b']['note'] ?? null;

    $_unreadable = $unreadable->safe(['a.b', 'a.b.c']);
    /** @psalm-check-type-exact $_unreadable = array{a: array{b: array{c: string, ...<array-key, mixed>}}} */
}

function wildcardRules(Request $request): void
{
    $_required = $request->validate(['lines' => 'required', 'lines.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_required = array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    $_element = $request->validate(['lines' => 'required|array', 'lines.*' => 'required', 'lines.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_element = array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */

    $_closed = $request->validate(['lines' => 'required|array', 'lines.*' => 'array', 'lines.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_closed = array{lines: list<array{id: int|numeric-string}>} */

    $_noParent = $request->validate(['lines.*' => 'array', 'lines.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_noParent = array{lines?: list<array{id: int|numeric-string}>} */

    $_ancestor = $request->validate(['data' => 'required', 'data.items.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_ancestor = array{data: array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>, ...<array-key, mixed>}} */

    $_reversed = $request->validate(['lines.*.id' => 'required|integer', 'lines' => 'required']);
    /** @psalm-check-type-exact $_reversed = array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */
}

function listRuleAsParent(Request $request, string $rule): void
{
    $_element = $request->validate(['p' => 'required', 'p.*' => 'string', 'p.id' => 'required|string']);
    /** @psalm-check-type-exact $_element = array{p: array{id: string, ...<array-key, mixed>}} */

    $_child = $request->validate(['p' => 'required', 'p.*.id' => 'required|integer', 'p.k' => 'required|array']);
    /** @psalm-check-type-exact $_child = array{p: array{k: array<array-key, mixed>, ...<array-key, mixed>}} */

    $_unreadableElement = $request->validate(['lines.*' => $rule, 'lines.*.id' => 'required|integer']);
    /** @psalm-check-type-exact $_unreadableElement = array{lines?: list<array{id: int|numeric-string, ...<array-key, mixed>}>} */
}

function propagation(Request $request, string $rule): void
{
    $_unreadable = $request->validate(['a' => $rule, 'a.b' => $rule, 'a.b.c' => 'required|string']);
    /** @psalm-check-type-exact $_unreadable = array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}} */

    // A level without a rule of its own is below `a` too
    $_noRule = $request->validate(['a' => 'required', 'a.b.c' => 'required|string']);
    /** @psalm-check-type-exact $_noRule = array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}} */

    $_down = $request->validate(['a' => 'required', 'a.b' => 'required|array', 'a.b.c' => 'required|string']);
    /** @psalm-check-type-exact $_down = array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}} */

    $_reversed = $request->validate(['a.b.c' => 'required|string', 'a.b' => 'required|array', 'a' => 'required']);
    /** @psalm-check-type-exact $_reversed = array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}} */

    $_notUp = $request->validate(['a' => 'required|array', 'a.b' => 'required', 'a.b.c' => 'required|string']);
    /** @psalm-check-type-exact $_notUp = array{a: array{b: array{c: string, ...<array-key, mixed>}}} */
}
?>
--EXPECTF--
