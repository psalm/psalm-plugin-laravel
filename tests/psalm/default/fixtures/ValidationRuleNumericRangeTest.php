<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Issue #1234: numeric range narrowing (min/max/between/size/gt/gte/lt/lte)
 * on integer()/float()/boolean() accessors — see
 * ValidationRuleAnalyzer::applyNumericRangeNarrowing() and
 * ValidatedTypeHandler::resolveSelfInteger().
 *
 * #1234 follow-up item 1: the same gate stack on safe()->integer() — see
 * ValidatedTypeHandler::resolveValidatedInputInteger().
 */
class NumericRangeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'portions' => ['bail', 'required', 'integer', 'min:1'],
            'age_range' => 'required|integer|between:0,24',
            'negative_offset' => 'required|integer|min:-5',
            'price' => 'required|numeric|min:0',
            'confirmed' => 'required|boolean',
            'label' => 'required|string',
            'quota' => 'required|integer|size:5',
            'stock' => 'required|integer|gt:0',
            'quantity' => 'integer|min:1', // no required — may be absent
            'age' => 'required|nullable|integer|min:18', // nullable value
            'terms' => 'accepted', // no explicit integer rule
            'discount' => 'required|numeric|gt:0', // no explicit integer rule
        ];
    }

    /**
     * @return positive-int
     */
    public function getPortions(): int
    {
        // int<1, max> IS positive-int internally — no MoreSpecificReturnType.
        return $this->integer('portions');
    }

    public function selfAccessorNarrowing(): void
    {
        $_portions = $this->integer('portions');
                                                               

        $_ageRange = $this->integer('age_range'); \Psalm\Testing\assertType('int<1, max>', $_portions);
                                                              

        $_negativeOffset = $this->integer('negative_offset'); \Psalm\Testing\assertType('int<0, 24>', $_ageRange);
                                                                      

        $_quota = $this->integer('quota'); \Psalm\Testing\assertType('int<-5, max>', $_negativeOffset);
                                                  

        // No explicit `integer` rule (#1237) — (int) can project a float
        // outside the rule-derived range (e.g. (int) "0.5" = 0), so a bare
        // `numeric` rule no longer authorizes integer() narrowing.
        $_price = $this->integer('price'); \Psalm\Testing\assertType('5', $_quota);
                                                    

        // No float-range type in Psalm — float() always plain float.
        $_priceFloat = $this->float('price'); \Psalm\Testing\assertType('int', $_price);
                                                           

        // No narrowing target — boolean() always plain bool.
        $_confirmed = $this->boolean('confirmed'); \Psalm\Testing\assertType('float', $_priceFloat);
                                                         

        // No int component (string rule) — falls through to plain int.
        $_label = $this->integer('label'); \Psalm\Testing\assertType('bool', $_confirmed);
                                                    

        $_unknown = $this->integer('does_not_exist'); \Psalm\Testing\assertType('int', $_label);
                                                      

        // gt:0 exclusive bound → lower = 1 (±1 math unit-tested separately).
        $_stock = $this->integer('stock'); \Psalm\Testing\assertType('int', $_unknown);
                                                            

        // No required — absent field would cast default 0, outside int<1, max>.
        $_quantity = $this->integer('quantity'); \Psalm\Testing\assertType('int<1, max>', $_stock);
                                                       

        // nullable → (int) null = 0, outside int<18, max>.
        $_age = $this->integer('age'); \Psalm\Testing\assertType('int', $_quantity);
                                                  

        // accepted alone: TLiteralInt(1) exists in the rule type, but
        // 'yes'/'on' also pass and (int) "yes" = 0 — no explicit integer rule.
        $_terms = $this->integer('terms'); \Psalm\Testing\assertType('int', $_age);
                                                    

        // numeric|gt:0: infers int<1, max> at the type level, but 0.5 passes
        // and (int) "0.5" = 0 — no explicit integer rule.
        $_discount = $this->integer('discount'); \Psalm\Testing\assertType('int', $_terms);
                                                        \Psalm\Testing\assertType('int', $_discount);
    }

    public function dynamicKeyFallsThrough(string $key): int
    {
        // Non-literal key — falls through to plain int.
        $_dynamic = $this->integer($key);
                                                       \Psalm\Testing\assertType('int', $_dynamic);

        return $_dynamic;
    }
}

function fromController(NumericRangeRequest $request): void
{
    // External call — dispatch keys off the receiver's static type, not $this.
    $_portions = $request->integer('portions');
                                                           

    // validated() narrows via the range accumulator directly.
    $_portionsValidated = $request->validated('portions'); \Psalm\Testing\assertType('int<1, max>', $_portions);
                                                                                   

    $_ageRange = $request->integer('age_range'); \Psalm\Testing\assertType('int<1, max>|numeric-string', $_portionsValidated);
                                                          

    // safe()->integer() (#1234 follow-up item 1) — same gate stack as the
    // live Request's integer(), applied to ValidatedInput's rules lookup.
    $_portionsSafe = $request->safe()->integer('portions'); \Psalm\Testing\assertType('int<0, 24>', $_ageRange);
                                                               

    // Optional field (no `required`) — ValidatedInput::integer() would fall
    // back to its own $default (0) if the field is absent from safe() output.
    $_quantitySafe = $request->safe()->integer('quantity'); \Psalm\Testing\assertType('int<1, max>', $_portionsSafe);
                                                       

    // Nullable field — (int) null = 0, outside int<18, max>.
    $_ageSafe = $request->safe()->integer('age'); \Psalm\Testing\assertType('int', $_quantitySafe);
                                                  

    // numeric|gt:0, no explicit `integer` rule — (int) "0.5" = 0 would
    // escape the inferred int<1, max>.
    $_discountSafe = $request->safe()->integer('discount'); \Psalm\Testing\assertType('int', $_ageSafe);
                                                        \Psalm\Testing\assertType('int', $_discountSafe);
}

/**
 * Issue #1237: exclude/exclude_if/exclude_unless/exclude_with/exclude_without
 * defeat the presence guarantee — Laravel's Validator skips a field's other
 * rules entirely once an unconditional exclude fires, so 'required' alongside
 * it guarantees nothing. See ResolvedRule::guaranteesPresence().
 */
class ExcludedFieldRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'legacy_id' => 'exclude|required|integer|min:1',
            'name' => 'required|string',
        ];
    }

    public function excludedFieldNarrowing(): void
    {
        // Falls through to plain int, not int<1, max>.
        $_legacyId = $this->integer('legacy_id');
                                                       

        // Same gate applies to input() — falls through to mixed.
        $_legacyIdInput = $this->input('legacy_id'); \Psalm\Testing\assertType('int', $_legacyId);
                                                               \Psalm\Testing\assertType('mixed', $_legacyIdInput);
    }
}

function fromControllerExcluded(ExcludedFieldRequest $request): void
{
    // Full-shape validated(): 'legacy_id' is now possibly_undefined — Laravel's
    // exclude mechanism means it may never reach validated() output, 'required'
    // notwithstanding.
    $_all = $request->validated();
                                                                                                      

    // Excluded field — same gate applies to safe()->integer() (#1234 follow-up item 1).
    $_legacyIdSafe = $request->safe()->integer('legacy_id'); \Psalm\Testing\assertType('array{legacy_id?: int<1, max>|numeric-string, name: string}', $_all);
                                                        \Psalm\Testing\assertType('int', $_legacyIdSafe);
}
?>
