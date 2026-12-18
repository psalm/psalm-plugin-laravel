--FILE--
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

function spread_mid_rules(SpreadMidRulesRequest $request): void
{
    $_validated = $request->validated();
    /** @psalm-check-type-exact $_validated = array{name: string, ...<array-key, mixed>} */

    // `age` may be validated: an unlisted key of the open shape, not an invalid offset
    $_age = $request->validated()['age'];
    /** @psalm-check-type-exact $_age = mixed */

    $_safe = $request->safe(['age', 'name']);
    /** @psalm-check-type-exact $_safe = array{name: string, ...<array-key, mixed>} */
}

function unknown_key_mid_rules(UnknownKeyMidRulesRequest $request): void
{
    $_validated = $request->validated();
    /** @psalm-check-type-exact $_validated = array{name: string, ...<array-key, mixed>} */
}

function constant_key_mid_rules(ConstantKeyMidRulesRequest $request): void
{
    $_validated = $request->validated();
    /** @psalm-check-type-exact $_validated = array{age: int|numeric-string, name: string, nickname: string} */
}

/** @param array<string, string> $extra */
function inline_spread_mid_rules(Request $request, array $extra): void
{
    $_validated = $request->validate(['age' => 'required|integer', ...$extra, 'name' => 'required|string']);
    /** @psalm-check-type-exact $_validated = array{name: string, ...<array-key, mixed>} */
}
?>
--EXPECTF--
PossiblyUndefinedStringArrayOffset on line %d: Possibly undefined array offset ''age'' is risky given expected type 'array-key'. Consider using isset beforehand.
