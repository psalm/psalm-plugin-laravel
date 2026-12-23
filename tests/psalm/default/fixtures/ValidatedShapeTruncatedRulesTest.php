<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * A spread or a key that can't be told replaces any rule written before it, so those rules are dropped. The
 * fields Laravel still validates are then unknown: the validated() shape stays open instead of sealed on the rules
 * written after it.
 */
final class SpreadMidRulesRequest extends FormRequest
{
    /** @return array<string, string> */
    private function extra(): array
    {
        return [];
    }

    public function rules(): array
    {
        return ['age' => 'required|integer', ...$this->extra(), 'name' => 'required|string'];
    }
}

final class UnknownKeyMidRulesRequest extends FormRequest
{
    private function key(): string
    {
        return 'nickname';
    }

    public function rules(): array
    {
        return ['age' => 'required|integer', $this->key() => 'string', 'name' => 'required|string'];
    }
}

/** A class-constant key with a literal value is that field: nothing is dropped and the shape stays sealed. */
final class ConstantKeyMidRulesRequest extends FormRequest
{
    public const NICKNAME = 'nickname';

    public function rules(): array
    {
        return ['age' => 'required|integer', self::NICKNAME => 'required|string', 'name' => 'required|string'];
    }
}

/** A spread can add `items.*` child rules too, so each item may hold fields beyond `id`. */
final class SpreadMidWildcardRulesRequest extends FormRequest
{
    /** @return array<string, string> */
    private function extra(): array
    {
        return [];
    }

    public function rules(): array
    {
        return ['items.*.bio' => 'string', ...$this->extra(), 'items.*.id' => 'required|integer'];
    }
}

/**
 * PHP stores an integer-like string key (`'0'`) as an int, which is no field name: such a key is not told, whether
 * written as a literal or through a constant.
 */
final class IntegerLikeConstantKeyRequest extends FormRequest
{
    public const ZERO = '0';

    public function rules(): array
    {
        return [self::ZERO => 'string', 'name' => 'required|string'];
    }
}

final class IntegerLikeLiteralKeyRequest extends FormRequest
{
    public function rules(): array
    {
        return ['0' => 'string', 'name' => 'required|string'];
    }
}

function spread_mid_rules(SpreadMidRulesRequest $request): void
{
    $_validated = $request->validated();
                                                                                           

    // `age` may be validated: an unlisted key of the open shape, not an invalid offset
    $_age = $request->validated()['age']; \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_validated); // error: PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''age'' is risky given expected type 'array-key'. Consider using isset beforehand."
                                                

    $_safe = $request->safe(['age', 'name']); \Psalm\Testing\assertType('mixed', $_age);
                                                                                       \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_safe);
}

function unknown_key_mid_rules(UnknownKeyMidRulesRequest $request): void
{
    $_validated = $request->validated();
                                                                                            \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_validated);
}

function constant_key_mid_rules(ConstantKeyMidRulesRequest $request): void
{
    $_validated = $request->validated();
                                                                                                                \Psalm\Testing\assertType('array{age: int|numeric-string, name: string, nickname: string}', $_validated);
}

function spread_mid_wildcard_rules(SpreadMidWildcardRulesRequest $request): void
{
    $_validated = $request->validated();
                                                                                                                                                  \Psalm\Testing\assertType('array{items?: list<array{id: int|numeric-string, ...<array-key, mixed>}>, ...<array-key, mixed>}', $_validated);
}

function integer_like_keys(IntegerLikeConstantKeyRequest $constant, IntegerLikeLiteralKeyRequest $literal): void
{
    $_constant = $constant->validated();
                                                                                          

    $_literal = $literal->validated(); \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_constant);
                                                                                          \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_literal);
}

/** @param array<string, string> $extra */
function inline_spread_mid_rules(Request $request, array $extra): void
{
    $_validated = $request->validate(['age' => 'required|integer', ...$extra, 'name' => 'required|string']);
                                                                                            \Psalm\Testing\assertType('array{name: string, ...<array-key, mixed>}', $_validated);
}
?>
