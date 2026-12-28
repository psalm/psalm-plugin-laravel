--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--SKIPIF--
<?php if (PHP_VERSION_ID < 80300) { echo 'skip typed class constants need PHP 8.3'; }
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

/**
 * `static::` is the class of the request object, which a subclass can give another value: the key is not told.
 */
class StaticKeyBaseRequest extends FormRequest
{
    public const string KEY = 'age';

    public function rules(): array
    {
        return [static::KEY => 'required|integer'];
    }
}

final class StaticKeyChildRequest extends StaticKeyBaseRequest
{
    public const string KEY = 'other';
}

/** A spread may add `items.*` child rules, so the `id` rule's escape is not the whole item's. */
final class WildcardSpreadRequest extends FormRequest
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

/** @psalm-suppress MixedOperand */
function static_key_base(StaticKeyBaseRequest $request): void
{
    header('X-Age: ' . $request->input('age'));
}

function wildcard_spread(WildcardSpreadRequest $request): \Illuminate\Http\RedirectResponse
{
    return redirect()->to('/')->header('X-Items', $request->array('items'));
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
TaintedHeader on line %d: Detected tainted header
TaintedHeader on line %d: Detected tainted header
