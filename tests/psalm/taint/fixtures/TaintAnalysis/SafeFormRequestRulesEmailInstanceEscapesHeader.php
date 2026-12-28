<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Email;

/**
 * `new Rules\Email()` carries the same header/cookie escape as the 'email'
 * string rule. The http-client sink still reports TaintedSSRF because the email
 * validator does not prevent SSRF (a valid email domain can resolve to an
 * internal host).
 */
final class ObjectEmailRequest extends FormRequest
{
    public function rules(): array
    {
        return ['team_email' => ['required', 'string', new Email()]];
    }
}

function direct(ObjectEmailRequest $request): \Illuminate\Http\RedirectResponse {
    (new \Illuminate\Http\Client\PendingRequest())->get($request->safe()->input('team_email')); // error: TaintedSSRF "Detected tainted network request"
    return redirect()->to('/')->header('X-Contact', $request->safe()->input('team_email'));
}
?>
