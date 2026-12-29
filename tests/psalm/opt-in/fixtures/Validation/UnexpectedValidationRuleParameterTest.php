<?php // parameters of validation rules that ignore them (#2745)

declare(strict_types=1);

namespace App\Sandbox\UnexpectedValidationRuleParameter;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class Controller
{
    use ValidatesRequests;

    public function store(Request $request): void
    {
        $this->validate($request, [
            'flag' => 'required:boolean', // error: UnexpectedValidationRuleParameter "The built-in validation rule 'required' takes no parameters: its check ignores 'boolean'"
            'name' => 'required|string:255', // error: UnexpectedValidationRuleParameter "rule 'string' takes no parameters: its check ignores '255'"
        ]);
        $this->validate($request, ['a' => ' STRING : 9']); // error: UnexpectedValidationRuleParameter "rule 'string'"
    }
}

/** @param array<string, mixed> $data */
function call_forms(Request $request, array $data): void
{
    Validator::make($data, ['a' => ['bail', 'nullable:x']])->validateWithBag('bag'); // error: UnexpectedValidationRuleParameter "rule 'nullable'"
    validator($data, ['a' => 'integer|Required:x']); // error: UnexpectedValidationRuleParameter "rule 'required'"
    $request->validate(rules: ['a' => 'string:9']); // error: UnexpectedValidationRuleParameter "rule 'string'"
}

final class StoreRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        if ($this->isMethod('post')) {
            return ['a' => 'string:9']; // error: UnexpectedValidationRuleParameter "rule 'string'"
        }

        // a closure's return is not the rule set
        $_closure = static fn(): array => ['a' => 'string:9'];
        $_other = static function (): array {
            return ['a' => 'string:9'];
        };

        /** @psalm-suppress UnexpectedValidationRuleParameter a suppression above the statement applies */
        return ['a' => 'string:9'];
    }
}

trait SharedRules
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['a' => 'string:9']; // error: UnexpectedValidationRuleParameter "rule 'string'"
    }
}

final class TraitRulesRequest extends FormRequest
{
    use SharedRules;
}

final class NotAFormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['a' => 'string:9'];
    }

    /** @param array<string, string> $rules */
    public function validate(array $rules): void {}

    public function run(): void
    {
        $this->validate(['a' => 'string:9']);
    }
}

final class OverridingController
{
    use ValidatesRequests;

    /** @param array<string, string> $rules */
    public function validate(Request $request, array $rules): void {}

    public function store(Request $request): void
    {
        $this->validate($request, ['a' => 'string:9']);
    }
}

/** @param array<string, mixed> $data */
function not_reported(Request $request, array $data, bool $strict, string $variable): void
{
    $request->validate([
        'ternary' => $strict ? 'string:9' : 'string',
        'when' => Rule::when($strict, 'string:9'),
        'variable' => $variable,
        'concatenation' => 'string:' . $variable,
        'max' => 'string|max:255',
        'regex' => 'regex:/a:b/',
        'alternation' => 'regex:/a|string:b/',
        'prohibited' => 'prohibited:x',
        'list' => 'list:x',
        'empty' => 'string:',
    ]);
    // `|` separates rules in a string, not in an element of the array form
    Validator::make($data, ['a' => 'in:red|string:blue']); // error: UnexpectedValidationRuleParameter "rule 'string'"
    Validator::make($data, ['a' => ['in:red|string:blue']]);
    $_config = ['memory' => 'string:1000'];
}
