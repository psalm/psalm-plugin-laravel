--CONFLICTS--
psalm-11959-SafeInlineValidateRuleEmailEscapesHeader
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Inline `$request->validate([...])` with `Rule::email()` carries the same
 * header/cookie escape as the 'email' string rule. TaintedSSRF is still
 * reported: a valid email address's domain can resolve to an internal host.
 */
/** @psalm-suppress MixedArgument */
function store(Request $request): RedirectResponse {
    $request->validate([
        'reply_to' => ['required', Rule::email()],
    ]);

    (new \Illuminate\Http\Client\PendingRequest())->get($request->input('reply_to'));
    return redirect()->to('/')->header('X-Contact', $request->input('reply_to'));
}
?>
--EXPECTF--
TaintedSSRF on line %d: Detected tainted network request
