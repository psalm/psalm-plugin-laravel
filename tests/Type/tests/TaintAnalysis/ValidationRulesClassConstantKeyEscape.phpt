--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

final class RuleKeys
{
    public const AGE = 'age';
}

/**
 * A class-constant rule key whose value is a literal names that field, so its rule's escape applies like a
 * string-literal key's; a spread written after it may still replace it.
 */
final class ConstantKeyAgeRequest extends FormRequest
{
    public const AGE = 'age';

    public function rules(): array
    {
        return [self::AGE => 'required|integer'];
    }
}

/** @psalm-suppress MixedOperand */
final class ConstantKeyController
{
    private const AGE = 'age';

    public function self_key(Request $request): void
    {
        $request->validate([self::AGE => 'required|integer']);

        header('X-Age: ' . $request->input('age'));
    }

    public function other_class_key(Request $request): void
    {
        $request->validate([RuleKeys::AGE => 'required|integer']);

        header('X-Age: ' . $request->input('age'));
    }

    /** @param array<string, string> $overrides */
    public function spread_after_constant_key(Request $request, array $overrides): void
    {
        $request->validate([self::AGE => 'required|integer', ...$overrides]);

        header('X-Age: ' . $request->input('age'));
    }
}

function form_request_constant_key(ConstantKeyAgeRequest $request): void
{
    header('X-Age: ' . $request->input('age'));
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
