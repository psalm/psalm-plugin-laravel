<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Positive: FormRequest::only() returns tainted input.
 *
 * Regression guard for the trait-composition chain on FormRequest:
 * FormRequest extends Request, Request uses InteractsWithInput,
 * InteractsWithInput uses InteractsWithData (where the stub lives after #823).
 * If any link in that chain breaks, the echo below stops firing TaintedHtml.
 */
final class OnlyAccessorRequest extends FormRequest
{
    public function rules(): array
    {
        return ['body' => 'required|string'];
    }
}

function render(OnlyAccessorRequest $request): void {
    $data = $request->only(['body']);

    echo $data['body']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", MixedArgument "Argument 1 of echo cannot be mixed, expecting string", PossiblyUndefinedStringArrayOffset "Possibly undefined array offset ''body'' is risky given expected type 'array-key'. Consider using isset beforehand."
}
?>
