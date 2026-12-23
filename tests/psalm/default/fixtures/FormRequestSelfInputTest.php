<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Type narrowing for $this->input('field') calls inside a FormRequest subclass.
 *
 * The plugin narrows $request->validated('field') / $request->safe()->input('field')
 * from controller code. ValidatedTypeHandler::resolveSelfInput() extends the same
 * rule-driven narrowing to $this->input(...) on the FormRequest itself, e.g. inside
 * prepareForValidation(), passedValidation(), withValidator(), or a custom helper.
 *
 * Soundness gate: only presence-guaranteed fields (required / present / accepted /
 * declined, and only when `sometimes` is absent) are narrowed. Optional fields
 * (sometimes, no required-style rule, conditional required_if / present_with
 * siblings, or fields not in rules()) fall through to the InteractsWithInput
 * stub's `mixed` return.
 *
 * Note: narrowing in `prepareForValidation()` is technically unsound — input()
 * reads the raw request data before the validator runs, so a `required|string`
 * rule does not guarantee the value is a string yet. This trade-off mirrors the
 * `validated()` design choice ("Option 1" in #1015): trust the rule for static
 * analysis precision. The `sometimes`/non-required gate keeps the unsoundness
 * scoped to fields the developer has explicitly asserted will be present.
 *
 * See issue #1015.
 */
class SelfEmailRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // required-style: presence-guaranteed, narrow.
            'email' => ['required', 'email'],
            'age' => ['required', 'integer'],
            'role' => ['required', 'in:admin,user,guest'],
            // present / accepted / declined: also presence-guaranteed.
            'comment' => ['present', 'string'],
            'terms' => ['accepted'],
            'no_marketing' => ['declined'],
            // Soundness bail-outs: each of these must stay mixed.
            'nickname' => ['sometimes', 'string'],
            'biography' => ['nullable', 'string'],
            'optional_email' => ['sometimes', 'required', 'email'],
            'spouse_name' => ['required_if:has_spouse,yes', 'string'],
            // Dotted nesting: required on the leaf narrows the leaf read.
            'profile.city' => ['required', 'string'],
        ];
    }

    #[\Override]
    public function prepareForValidation(): void
    {
        // Required + type rule — narrows.
        $_email = $this->input('email');
                                                       

        $_age = $this->input('age'); \Psalm\Testing\assertType('string', $_email);
                                                                 

        $_role = $this->input('role'); \Psalm\Testing\assertType('int|numeric-string', $_age);
                                                                      

        // present / accepted / declined — also narrow.
        $_comment = $this->input('comment'); \Psalm\Testing\assertType('\'admin\'|\'guest\'|\'user\'', $_role);
                                                         

        $_terms = $this->input('terms'); \Psalm\Testing\assertType('string', $_comment);
                                                                             

        $_no_marketing = $this->input('no_marketing'); \Psalm\Testing\assertType('\'1\'|\'on\'|\'true\'|\'yes\'|1|true', $_terms);
                                                                                      

        // sometimes alone → not presence-guaranteed, stay mixed.
        $_nickname = $this->input('nickname'); \Psalm\Testing\assertType('\'0\'|\'false\'|\'no\'|\'off\'|0|false', $_no_marketing);
                                                         

        // nullable without required → no presence guarantee.
        $_biography = $this->input('biography'); \Psalm\Testing\assertType('mixed', $_nickname);
                                                          

        // sometimes + required: Laravel's "if present, must be valid" semantics
        // mean the field may still be absent. Narrowing would be unsound.
        $_optional_email = $this->input('optional_email'); \Psalm\Testing\assertType('mixed', $_biography);
                                                               

        // Conditional presence (required_if, required_with, present_if, accepted_if, …)
        // is runtime-dependent — does not flip `required` in ResolvedRule.
        $_spouse_name = $this->input('spouse_name'); \Psalm\Testing\assertType('mixed', $_optional_email);
                                                            

        // Field not in rules() — stays mixed.
        $_unknown = $this->input('unknown'); \Psalm\Testing\assertType('mixed', $_spouse_name);
                                                        

        // Default-value form: union of rule type and default expression type,
        // matching the validated($key, $default) behaviour. Uses a non-string
        // default so the union is observable in the asserted type — a string
        // default would collapse to the rule's `string` type and not prove
        // the unioning fired.
        $_ageWithDefault = $this->input('age', false); \Psalm\Testing\assertType('mixed', $_unknown);
                                                                                  

        // Dotted nesting: required leaf narrows the leaf read.
        $_city = $this->input('profile.city'); \Psalm\Testing\assertType('false|int|numeric-string', $_ageWithDefault);
                                                       \Psalm\Testing\assertType('string', $_city);
    }

    public function customWithDynamicKey(string $key): mixed
    {
        // Non-literal key falls through to the stub's mixed return — the
        // handler only narrows when the field name is a single string literal.
        $_dynamic = $this->input($key);
                                                         \Psalm\Testing\assertType('mixed', $_dynamic);

        return $_dynamic;
    }

    #[\Override]
    public function passedValidation(): void
    {
        // Same narrowing applies in every lifecycle hook on the subclass.
        $_email = $this->input('email');
                                                        \Psalm\Testing\assertType('string', $_email);
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        // Mid-validation hook (convention, not an abstract on FormRequest)
        // — same narrowing fires here.
        $_role = $this->input('role');
                                                                       \Psalm\Testing\assertType('\'admin\'|\'guest\'|\'user\'', $_role);
    }

    public function customHelper(): string
    {
        // Custom helpers on the FormRequest get the same narrowing.
        $_role = $this->input('role');
                                                                       \Psalm\Testing\assertType('\'admin\'|\'guest\'|\'user\'', $_role);

        return $_role;
    }
}

/**
 * Inherited rules(): a child subclass with no own rules() falls back to the
 * parent's rules() — `getRulesForFormRequest()` walks `parent_class` in
 * ValidationRuleAnalyzer::extractRulesFromClass(). Locks in that
 * `getCalledFqClasslikeName()` correctly resolves to the child subclass at
 * the call site, and the walk hits the parent's `rules()` method.
 */
class ChildEmailRequest extends SelfEmailRequest
{
    public function customChildAccessor(): string
    {
        $_email = $this->input('email');
                                                        \Psalm\Testing\assertType('string', $_email);

        return $_email;
    }
}

function fromController(SelfEmailRequest $request): void
{
    // Comparison: controller-side narrowing via validated() works as designed.
    $_email = $request->validated('email');
                                                   

    $_age = $request->validated('age'); \Psalm\Testing\assertType('string', $_email);
                                                             

    $_role = $request->validated('role'); \Psalm\Testing\assertType('int|numeric-string', $_age);
                                                                   \Psalm\Testing\assertType('\'admin\'|\'guest\'|\'user\'', $_role);
}
?>
