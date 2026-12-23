<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * #1234 follow-up item 6: boolean() literal precision — an unconditional
 * `accepted` rule narrows to literal `true`, `declined` to literal `false`.
 * See ValidatedTypeHandler::resolveSelfBoolean().
 */
class BooleanLiteralRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'terms' => 'required|accepted',
            'newsletter' => 'required|declined',
            // Conditional — never authorizes literal precision.
            'promo' => 'accepted_if:plan,pro',
            // No `required` — presence not guaranteed.
            'optional_terms' => 'sometimes|accepted',
            // nullable → filter_var(null, FILTER_VALIDATE_BOOLEAN) = false,
            // outside the claimed literal `true`.
            'nullable_terms' => 'required|nullable|accepted',
            // Plain `boolean` rule — no literal to narrow to.
            'flag' => 'required|boolean',
            // Contradictory (both present) — the mutual-exclusion guard in
            // resolveSelfBoolean() must fall through to plain bool rather
            // than pick either literal.
            'contradictory' => 'required|accepted|declined',
        ];
    }

    public function booleanNarrowing(): void
    {
        $_terms = $this->boolean('terms');
                                                     

        $_newsletter = $this->boolean('newsletter'); \Psalm\Testing\assertType('true', $_terms);
                                                           

        $_promo = $this->boolean('promo'); \Psalm\Testing\assertType('false', $_newsletter);
                                                     

        $_optionalTerms = $this->boolean('optional_terms'); \Psalm\Testing\assertType('bool', $_promo);
                                                             

        $_nullableTerms = $this->boolean('nullable_terms'); \Psalm\Testing\assertType('bool', $_optionalTerms);
                                                             

        $_flag = $this->boolean('flag'); \Psalm\Testing\assertType('bool', $_nullableTerms);
                                                    

        $_contradictory = $this->boolean('contradictory'); \Psalm\Testing\assertType('bool', $_flag);
                                                             

        $_unknown = $this->boolean('does_not_exist'); \Psalm\Testing\assertType('bool', $_contradictory);
                                                        \Psalm\Testing\assertType('bool', $_unknown);
    }

    public function dynamicKeyFallsThrough(string $key): bool
    {
        $_dynamic = $this->boolean($key);
                                                        \Psalm\Testing\assertType('bool', $_dynamic);

        return $_dynamic;
    }
}

function fromController(BooleanLiteralRequest $request): void
{
    // External call — dispatch keys off the receiver's static type, not $this.
    $_terms = $request->boolean('terms');
                                                 

    $_newsletter = $request->boolean('newsletter'); \Psalm\Testing\assertType('true', $_terms);
                                                        \Psalm\Testing\assertType('false', $_newsletter);
}
?>
