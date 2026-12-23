<?php declare(strict_types=1);

use Illuminate\Session\Store;

function test_session_store_types(Store $session): void
{
    $_get = $session->get('key');
                                                

    $_getDefault = $session->get('key', 'default'); \Psalm\Testing\assertType('mixed', $_get);
                                                       

    $_pull = $session->pull('key'); \Psalm\Testing\assertType('mixed', $_getDefault);
                                                 

    $_remove = $session->remove('key'); \Psalm\Testing\assertType('mixed', $_pull);
                                                   

    $_all = $session->all(); \Psalm\Testing\assertType('mixed', $_remove);
                                                

    $_only = $session->only(['key1', 'key2']); \Psalm\Testing\assertType('array', $_all);
                                                 

    $_except = $session->except(['key1']); \Psalm\Testing\assertType('array', $_only);
                                                   

    // getOldInput() with key → mixed, without key → array
    $_oldInput = $session->getOldInput('email'); \Psalm\Testing\assertType('array', $_except);
                                                     

    $_allOldInput = $session->getOldInput(); \Psalm\Testing\assertType('mixed', $_oldInput);
                                                                       

    $_remember = $session->remember('key', fn () => 'value'); \Psalm\Testing\assertType('array<string, mixed>', $_allOldInput);
                                                     

    $_previousUrl = $session->previousUrl(); \Psalm\Testing\assertType('mixed', $_remember);
                                                               \Psalm\Testing\assertType('null|string', $_previousUrl);
}
?>
