<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use function Psalm\Testing\assertType;

class StoreUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'age' => 'required|integer',
            'score' => 'required|numeric',
            'role' => 'in:admin,user,guest',
            'bio' => 'nullable|string',
            'nickname' => 'sometimes|string',
        ];
    }
}

function testValidatedSingleField(StoreUserRequest $request): void
{
    // string rule → string
    $_name = $request->validated('name');

    // integer rule → int|numeric-string
    $_age = $request->validated('age');
    assertType('string', $_name);

    // numeric rule → float|int|numeric-string
    $_score = $request->validated('score');
    assertType('int|numeric-string', $_age);

    // in rule → literal union
    $_role = $request->validated('role');
    assertType('float|int|numeric-string', $_score);

    // nullable string → null|string
    $_bio = $request->validated('bio');
    assertType('\'admin\'|\'guest\'|\'user\'', $_role);
    assertType('null|string', $_bio);
}

function testValidatedWithDefault(StoreUserRequest $request): void
{
    // validated('field', default) → union of rule type and default type
    $_nameWithDefault = $request->validated('name', 'anonymous');

    $_ageWithDefault = $request->validated('age', 0);
    assertType('string', $_nameWithDefault);
    assertType('0|int|numeric-string', $_ageWithDefault);
}

function testValidatedFullShape(StoreUserRequest $request): void
{
    $_all = $request->validated();
    assertType('array{age: int|numeric-string, bio?: null|string, name: string, nickname?: string, role?: \'admin\'|\'guest\'|\'user\', score: float|int|numeric-string}', $_all);
}

class WildcardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => 'required|array',
            'tags.*' => 'string',
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.name' => 'required|string',
        ];
    }
}

function testWildcardRules(WildcardRequest $request): void
{
    $_all = $request->validated();
    assertType('array{tags: list<string>, items: list<array{id: int|numeric-string, name: string}>}', $_all);
}

function testSafeReturnsValidatedInput(StoreUserRequest $request): void
{
    $_safe = $request->safe();
    assertType('\\Illuminate\\Support\\ValidatedInput<StoreUserRequest>', $_safe);
}

function testSafeWithKeys(StoreUserRequest $request): void
{
    // safe(['key1', 'key2']) → partial array shape with only those fields
    $_partial = $request->safe(['name', 'age']);
    assertType('array{name: string, age: int|numeric-string}', $_partial);
}

function testSafeInputNarrowsType(StoreUserRequest $request): void
{
    // safe() returns ValidatedInput<StoreUserRequest>, so input('field') is narrowed
    $safe = $request->safe();
    $_name = $safe->input('name');

    $_age = $safe->input('age');
    assertType('string', $_name);

    // str()/string() always return Stringable regardless of rule — fall through to stub
    $_nameStr = $safe->str('name');
    assertType('int|numeric-string', $_age);

    $_nameString = $safe->string('name');
    assertType('\\Illuminate\\Support\\Stringable', $_nameStr);
    assertType('\\Illuminate\\Support\\Stringable', $_nameString);
}

class AcceptDeclineRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'terms' => 'accepted',
            'opt_out' => 'declined',
        ];
    }
}

function testAcceptedDeclinedTypes(AcceptDeclineRequest $request): void
{
    $_terms = $request->validated('terms');

    $_optOut = $request->validated('opt_out');
    assertType('\'1\'|\'on\'|\'true\'|\'yes\'|1|true', $_terms);
    assertType('\'0\'|\'false\'|\'no\'|\'off\'|0|false', $_optOut);
}

function testInlineValidate(\Illuminate\Http\Request $request): void
{
    // $request->validate([...]) → array shape from inline rules
    $_data = $request->validate([
        'count' => 'required|integer',
        'label' => 'required|string',
    ]);
    assertType('array{count: int|numeric-string, label: string}', $_data);
}

function testInlineValidateArrayFormat(\Illuminate\Http\Request $request): void
{
    // Array format rules
    $_data = $request->validate([
        'id' => ['required', 'uuid'],
        'active' => ['boolean'],
    ]);
    assertType('array{active?: \'0\'|\'1\'|0|1|bool, id: string}', $_data);
}

class NestedAddressRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'address.city' => 'required|string',
            'address.zip' => 'required|string',
        ];
    }
}

function testNestedDotNotationShape(NestedAddressRequest $request): void
{
    $_all = $request->validated();
    assertType('array{address: array{city: string, zip: string}}', $_all);
}

class MixedFlatAndNestedRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'address.city' => 'required|string',
            'address.street' => 'required|string',
        ];
    }
}

function testMixedFlatAndNestedShape(MixedFlatAndNestedRequest $request): void
{
    $_all = $request->validated();
    assertType('array{address: array{city: string, street: string}, name: string}', $_all);
}

class DeepNestedRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'billing.address.city' => 'required|string',
            'billing.address.street' => 'required|string',
        ];
    }
}

function testDeepNestingShape(DeepNestedRequest $request): void
{
    $_all = $request->validated();
    assertType('array{billing: array{address: array{city: string, street: string}}}', $_all);
}

class OptionalNestedFieldRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'contact.email' => 'required|string',
            'contact.phone' => 'sometimes|string',
        ];
    }
}

function testOptionalNestedField(OptionalNestedFieldRequest $request): void
{
    $_all = $request->validated();
    assertType('array{contact: array{email: string, phone?: string}}', $_all);
}

class NullableNestedFieldRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user.name' => 'required|string',
            'user.bio' => 'nullable|string',
        ];
    }
}

function testNullableNestedField(NullableNestedFieldRequest $request): void
{
    $_all = $request->validated();
    assertType('array{user: array{bio?: null|string, name: string}}', $_all);
}

function testNestedDotNotationSingleField(NestedAddressRequest $request): void
{
    // validated('field') still works with dot-notation keys
    $_city = $request->validated('address.city');
    assertType('string', $_city);
}

function testInlineValidateDotNotation(\Illuminate\Http\Request $request): void
{
    $_data = $request->validate([
        'user.name' => 'required|string',
        'user.email' => 'required|email',
    ]);
    assertType('array{user: array{email: string, name: string}}', $_data);
}

// --- Edge cases: dot-notation combined with wildcards ---

class NestedWithWildcardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta.tags' => 'required|array',
            'meta.tags.*' => 'string',
            'meta.description' => 'required|string',
        ];
    }
}

function testNestedDotNotationWithWildcardSibling(NestedWithWildcardRequest $request): void
{
    // Wildcard (tags.*) resolved to list<string> by resolveRules(),
    // then dot-notation nesting groups tags and description under meta.
    $_all = $request->validated();
    assertType('array{meta: array{description: string, tags: list<string>}}', $_all);
}

// --- Edge case: parent key with own rule alongside nested children ---

class ParentWithOwnRuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user' => 'required|array',
            'user.name' => 'required|string',
            'user.email' => 'required|string',
        ];
    }
}

function testParentWithOwnRuleAndChildren(ParentWithOwnRuleRequest $request): void
{
    // Parent 'user' has its own 'array' rule, but children provide the precise shape.
    // The nested shape takes precedence over the parent's generic array type.
    $_all = $request->validated();
    assertType('array{user: array{email: string, name: string}}', $_all);
}

// --- Edge case: safe() with nested dot-notation keys ---

function testSafeWithNestedDotNotationKeys(NestedAddressRequest $request): void
{
    // safe() with dot-notation keys filters by exact flat key,
    // then buildArrayShape() nests the result.
    $_partial = $request->safe(['address.city']);
    assertType('array{address: array{city: string}}', $_partial);
}

function testSafeWithAllNestedDotNotationKeys(NestedAddressRequest $request): void
{
    $_all = $request->safe(['address.city', 'address.zip']);
    assertType('array{address: array{city: string, zip: string}}', $_all);
}

function testSafeInputWithDotNotationKey(NestedAddressRequest $request): void
{
    // ValidatedInput::input() resolves via template parameter extraction,
    // then does a flat key lookup — same as validated('address.city').
    $safe = $request->safe();
    $_city = $safe->input('address.city');
    assertType('string', $_city);
}

// --- Edge case: optional parent group with sometimes|array ---

class OptionalParentGroupRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'settings' => 'sometimes|array',
            'settings.theme' => 'required|string',
        ];
    }
}

function testOptionalParentGroupWithChildren(OptionalParentGroupRequest $request): void
{
    // Parent 'settings' is sometimes|array, so the nested group is possibly undefined.
    $_all = $request->validated();
    assertType('array{settings?: array{theme: string}}', $_all);
}

// --- Edge case: nullable parent with nested rules (#2733) ---

class NullableParentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'profile' => 'present|nullable|array',
            'profile.id' => 'integer',
        ];
    }
}

function testNullableParentKeepsNull(NullableParentRequest $request): void
{
    $data = $request->validated();
    assertType('array{profile: array{id?: int|numeric-string}|null}', $data);

    if ($data['profile'] === null) {
        echo 'no profile';
    }
}

function testNullableParentInline(\Illuminate\Http\Request $request): void
{
    $_conditional = $request->validate([
        'profile' => 'present|nullable|array',
        'profile.id' => 'required_with:profile|integer',
    ]);
    assertType('array{profile: array{id?: int|numeric-string}|null}', $_conditional);

    $_deep = $request->validate([
        'user.profile' => 'present|nullable|array',
        'user.profile.id' => 'integer',
    ]);
    assertType('array{user: array{profile: array{id?: int|numeric-string}|null}}', $_deep);

    // A required descendant fails on a null ancestor, so it cannot be null
    $_requiredChild = $request->validate([
        'profile' => 'present|nullable|array',
        'profile.id' => 'required|integer',
    ]);
    assertType('array{profile: array{id: int|numeric-string}}', $_requiredChild);

    $_requiredGrandchild = $request->validate([
        'profile' => 'present|nullable|array',
        'profile.owner' => 'nullable|array',
        'profile.owner.id' => 'required|integer',
    ]);
    assertType('array{profile: array{owner?: array{id: int|numeric-string}}}', $_requiredGrandchild);
}
?>
