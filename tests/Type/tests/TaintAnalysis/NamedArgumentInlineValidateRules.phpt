--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Inline validate(): the rules are the `$rules` argument wherever a named call puts it. Reading the
 * first written argument (the messages) as the rules would drop the `email` rule's escape.
 *
 * @psalm-suppress MixedOperand
 */
function storeWithReorderedNamedArguments(Request $request): RedirectResponse {
    $request->validate(messages: ['email.email' => 'Enter a valid email.'], rules: ['email' => 'email']);

    header('X-User: ' . $request->input('email'));

    return redirect()->to('/');
}

/**
 * `validateWithBag($errorBag, $rules)`: the rules are the second parameter, however they are written.
 *
 * @psalm-suppress MixedOperand
 */
function storeWithBagAndNamedRulesFirst(Request $request): RedirectResponse {
    $request->validateWithBag(rules: ['email' => 'email'], errorBag: 'login');

    header('X-User: ' . $request->input('email'));

    return redirect()->to('/');
}

/**
 * A spread written after the `email` rule can replace it, so the rule's escape must not apply.
 *
 * @param array<string, string> $overrides
 * @psalm-suppress MixedOperand
 */
function storeWithRuleReplaceableBySpread(Request $request, array $overrides): RedirectResponse {
    $request->validate(messages: [], rules: ['email' => 'email', ...$overrides]);

    header('X-User: ' . $request->input('email'));

    return redirect()->to('/');
}

/**
 * A rule written after the spread replaces whatever the spread gave its key, so its escape still applies.
 *
 * @param array<string, string> $base
 * @psalm-suppress MixedOperand
 */
function storeWithRuleAfterSpread(Request $request, array $base): RedirectResponse {
    $request->validate(messages: [], rules: [...$base, 'email' => 'email']);

    header('X-User: ' . $request->input('email'));

    return redirect()->to('/');
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
