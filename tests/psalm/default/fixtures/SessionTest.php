<?php declare(strict_types=1);

use Illuminate\Session\Store;
use function Psalm\Testing\assertType;

function test_session_store_types(Store $session): void
{
    $_get = $session->get('key');

    $_getDefault = $session->get('key', 'default');
    assertType('mixed', $_get);

    $_pull = $session->pull('key');
    assertType('mixed', $_getDefault);

    $_remove = $session->remove('key');
    assertType('mixed', $_pull);

    $_all = $session->all();
    assertType('mixed', $_remove);

    $_only = $session->only(['key1', 'key2']);
    assertType('array', $_all);

    $_except = $session->except(['key1']);
    assertType('array', $_only);

    // getOldInput() with key → mixed, without key → array
    $_oldInput = $session->getOldInput('email');
    assertType('array', $_except);

    $_allOldInput = $session->getOldInput();
    assertType('mixed', $_oldInput);

    $_remember = $session->remember('key', fn () => 'value');
    assertType('array<string, mixed>', $_allOldInput);

    $_previousUrl = $session->previousUrl();
    assertType('mixed', $_remember);
    assertType('null|string', $_previousUrl);
}
?>
