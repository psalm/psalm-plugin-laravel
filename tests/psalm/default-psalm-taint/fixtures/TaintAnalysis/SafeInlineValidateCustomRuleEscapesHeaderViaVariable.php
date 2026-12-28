<?php declare(strict_types=1);

namespace App\Rules;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Variable-binding variant of SafeInlineValidateCustomRuleEscapesHeader.
 *
 * The repro from #834: the rule's @psalm-taint-escape header bit must
 * survive when the input() return value is bound to a local variable
 * before the sink read. TaintedSSRF still fires (DNS resolution of a
 * valid domain can still hit an internal host); TaintedHeader must not.
 *
 * @psalm-taint-escape header
 * @psalm-taint-escape redirect
 * @psalm-taint-escape url_component
 * @psalm-taint-escape url_path
 * @psalm-taint-escape cookie
 */
final class InlineDnsRuleViaVariable implements ValidationRule
{
    #[\Override]
    public function validate(string $attribute, mixed $value, \Closure $fail): void {}
}

/**
 * @psalm-suppress MixedAssignment
 * @psalm-suppress MixedArgument
 */
function storeViaVariable(Request $request): RedirectResponse {
    $request->validate([
        'contact_email' => ['required', 'string', new InlineDnsRuleViaVariable()],
    ]);

    $boundEmail834 = $request->input('contact_email');

    (new \Illuminate\Http\Client\PendingRequest())->get($boundEmail834); // error: TaintedSSRF "Detected tainted network request"
    return redirect()->to($boundEmail834);
}
?>
