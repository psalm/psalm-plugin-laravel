--CONFLICTS--
taint-SafeSessionTaintStaysUnderItsKey
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Session\Store;

/**
 * Input stored under one session key, naming a key, or given as a default does not reach the read of another key.
 * The unique CONFLICTS key runs this file in its own Psalm run: the session store is shared by the whole program,
 * and another fixture may store input under a key Psalm does not know.
 */
function storeUnderLiteralKeys(Request $request): void {
    session(['tainted' => $request->input('q'), 'sibling' => 'home']);
}

function readKeyNamedByInput(Request $request): mixed {
    return session("{$request->string('prefix')}_username");
}

function readNullableKeyNamedByInput(Request $request): mixed {
    /** @var string|null $key */
    $key = $request->query('k');

    return session($key);
}

function readWithDefaults(Request $request, Store $session): void {
    $session->get('get_default', $request->input('q'));
    $session->pull('pull_default', $request->input('q'));
    $session->remember('remember_default', fn(): mixed => $request->input('q'));
    session('helper_default', $request->input('q'));
}

/** @psalm-taint-sink html $_value */
function render(mixed $_value): void {}

function readOtherKeys(Store $session): void {
    render(session('sibling'));
    render(session('other'));
    render($session->get('other'));
    render($session->pull('other'));
    render($session->remember('other', fn(): string => 'fallback'));
}
?>
--EXPECTF--
