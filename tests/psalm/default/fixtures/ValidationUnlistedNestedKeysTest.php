<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use function Psalm\Testing\assertType;

/**
 * Laravel returns the whole value of a key with nested rules, unlisted keys included, unless the key has a plain
 * `array` or `list` rule. Whatever is below a key returned whole is returned whole too. `array:k1,k2` rejects other
 * keys, which closes its own level once each of them has a rule.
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

    $_safeChild = $request->safe(['profile.id']);
    assertType('array<string, mixed>', $_safeParent);

    $_safeBoth = $request->safe(['profile', 'profile.id']);
    assertType('array{profile: array{id: int|numeric-string}}', $_safeChild);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_safeBoth);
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
    assertType('array{name: string, ...<array-key, mixed>}', $_safe);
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
    $_note = $open->validated()['profile']['note'] ?? null;
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_open);

    $_closed = $closed->validated();

    $_lines = $lines->validated();
    assertType('array{profile: array{id: int|numeric-string}}', $_closed);

    // Only the requested keys are selected, so the parent's value isn't
    $_safeChild = $open->safe(['profile.id']);
    assertType('array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_lines);

    $_safeParent = $open->safe(['profile', 'profile.id']);
    assertType('array{profile: array{id: int|numeric-string}}', $_safeChild);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_safeParent);
}

function parentRules(Request $request, string $rule): void
{
    $_required = $request->validate(['profile' => 'required', 'profile.id' => 'required|integer']);
    $_note = $_required['profile']['note'] ?? null;
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_required);

    $_nullable = $request->validate(['profile' => 'nullable', 'profile.id' => 'required|integer']);

    // A parameterised `array:` is not the plain `array` rule
    $_keys = $request->validate(['profile' => 'required|array:id,note', 'profile.id' => 'required|integer']);
    assertType('array{profile?: array{id: int|numeric-string, ...<array-key, mixed>}}', $_nullable);

    $_array = $request->validate(['profile' => 'required|array', 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_keys);

    $_list = $request->validate(['profile' => ['required', 'list'], 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string}}', $_array);

    $_none = $request->validate(['profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string}}', $_list);

    $_unreadable = $request->validate(['profile' => $rule, 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string}}', $_none);
    $_id = $_unreadable['profile']['id'];
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_unreadable);

    $_nestedUnreadable = $request->validate(['a.b' => $rule, 'a.b.c' => 'required|string']);

    $_unreadableAncestor = $request->validate(['data' => $rule, 'data.items.*.id' => 'required|integer']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_nestedUnreadable);

    // Not read statically, so left open although Laravel stringifies it to `array`
    $_object = $request->validate(['profile' => Rule::array(), 'profile.id' => 'required|integer']);
    assertType('array{data: array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>, ...<array-key, mixed>}}', $_unreadableAncestor);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_object);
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
    $_note = $_readable['a']['b']['note'] ?? null;
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_readable);

    $_unreadable = $unreadable->safe(['a.b', 'a.b.c']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_unreadable);
}

final class CoveredKeysRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required|array:id', 'profile.id' => 'required|integer'];
    }
}

final class AllListedKeysRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required|array:id,note', 'profile.id' => 'required|integer', 'profile.note' => 'required|string'];
    }
}

/** safe() closes a level only when every key `array:` allows there is selected. */
function selectedArrayKeys(CoveredKeysRequest $covered, AllListedKeysRequest $listed): void
{
    $_covered = $covered->safe(['profile', 'profile.id']);

    // The requested parent brings `note` along
    $_partly = $listed->safe(['profile', 'profile.id']);
    assertType('array{profile: array{id: int|numeric-string}}', $_covered);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_partly);
}

/** `array:k1,k2` rejects every other key, so the level is closed once each named key is listed. */
function arrayKeyRules(Request $request, string $rule, string $key): void
{
    $_elements = $request->validate([
        'images' => 'required|list',
        'images.*' => ['required', 'array:image'],
        'images.*.image' => ['filled', 'url'],
    ]);

    $_pipe = $request->validate(['profile' => 'required|array:id', 'profile.id' => 'required|integer']);
    assertType('array{images: list<array{image?: string}>}', $_elements);

    $_anyRule = $request->validate(['profile' => ['required', 'array:id,note', 'array:id'], 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string}}', $_pipe);

    // Demands the key, but allows others
    $_requiredKeys = $request->validate(['profile' => 'required|required_array_keys:id', 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string}}', $_anyRule);

    // The value is still copied whole, so only this level is closed
    $_below = $request->validate(['a' => 'required|array:b', 'a.b' => 'required|array', 'a.b.c' => 'required|string']);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_requiredKeys);

    $_belowNoRule = $request->validate(['a' => 'required|array:b', 'a.b.c' => 'required|string']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_below);

    $_underWhole = $request->validate(['a' => 'required', 'a.b' => 'required|array:c', 'a.b.c' => 'required|string']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_belowNoRule);

    // `note` may be there, its rule just can't be read
    $_unread = $request->validate(['profile' => 'required|array:id,note', 'profile.id' => 'required|integer', 'profile.note' => $rule]);
    assertType('array{a: array{b: array{c: string}, ...<array-key, mixed>}}', $_underWhole);

    $_openMap = $request->validate([$key => 'string', 'profile' => 'required|array:id', 'profile.id' => 'required|integer']);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}}', $_unread);
    assertType('array{profile: array{id: int|numeric-string, ...<array-key, mixed>}, ...<array-key, mixed>}', $_openMap);
}

function wildcardRules(Request $request): void
{
    $_required = $request->validate(['lines' => 'required', 'lines.*.id' => 'required|integer']);

    $_element = $request->validate(['lines' => 'required|array', 'lines.*' => 'required', 'lines.*.id' => 'required|integer']);
    assertType('array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_required);

    $_closed = $request->validate(['lines' => 'required|array', 'lines.*' => 'array', 'lines.*.id' => 'required|integer']);
    assertType('array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_element);

    $_noParent = $request->validate(['lines.*' => 'array', 'lines.*.id' => 'required|integer']);
    assertType('array{lines: list<array{id: int|numeric-string}>}', $_closed);

    $_ancestor = $request->validate(['data' => 'required', 'data.items.*.id' => 'required|integer']);
    assertType('array{lines?: list<array{id: int|numeric-string}>}', $_noParent);

    $_reversed = $request->validate(['lines.*.id' => 'required|integer', 'lines' => 'required']);
    assertType('array{data: array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>, ...<array-key, mixed>}}', $_ancestor);
    assertType('array{lines: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_reversed);
}

function listRuleAsParent(Request $request, string $rule): void
{
    $_element = $request->validate(['p' => 'required', 'p.*' => 'string', 'p.id' => 'required|string']);

    $_child = $request->validate(['p' => 'required', 'p.*.id' => 'required|integer', 'p.k' => 'required|array']);
    assertType('array{p: array{id: string, ...<array-key, mixed>}}', $_element);

    $_unreadableElement = $request->validate(['lines.*' => $rule, 'lines.*.id' => 'required|integer']);
    assertType('array{p: array{k: array<array-key, mixed>, ...<array-key, mixed>}}', $_child);
    assertType('array{lines?: list<array{id: int|numeric-string, ...<array-key, mixed>}>}', $_unreadableElement);
}

function propagation(Request $request, string $rule): void
{
    $_unreadable = $request->validate(['a' => $rule, 'a.b' => $rule, 'a.b.c' => 'required|string']);

    // A level without a rule of its own is below `a` too
    $_noRule = $request->validate(['a' => 'required', 'a.b.c' => 'required|string']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}}', $_unreadable);

    $_down = $request->validate(['a' => 'required', 'a.b' => 'required|array', 'a.b.c' => 'required|string']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}}', $_noRule);

    $_reversed = $request->validate(['a.b.c' => 'required|string', 'a.b' => 'required|array', 'a' => 'required']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}}', $_down);

    $_notUp = $request->validate(['a' => 'required|array', 'a.b' => 'required', 'a.b.c' => 'required|string']);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}, ...<array-key, mixed>}}', $_reversed);
    assertType('array{a: array{b: array{c: string, ...<array-key, mixed>}}}', $_notUp);
}
?>
