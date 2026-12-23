<?php declare(strict_types=1);

namespace App;

use Illuminate\Session\Store;

/**
 * Session Store::has(), hasAny(), exists(), keep() accept either a single key,
 * an array of keys, or variadic key arguments via func_get_args().
 */
function session_has_variadic(Store $session): void
{
    $_single = $session->has('user_id');
                                                  

    $_variadic = $session->has('user_id', 'user_role', 'csrf_token'); \Psalm\Testing\assertType('bool', $_single);
                                                    

    $_array = $session->has(['user_id', 'user_role']); \Psalm\Testing\assertType('bool', $_variadic);
                                                  \Psalm\Testing\assertType('bool', $_array);
}

function session_has_any_variadic(Store $session): void
{
    $_single = $session->hasAny('user_id');
                                                  

    $_variadic = $session->hasAny('user_id', 'guest_id'); \Psalm\Testing\assertType('bool', $_single);
                                                     \Psalm\Testing\assertType('bool', $_variadic);
}

function session_exists_variadic(Store $session): void
{
    $_single = $session->exists('user_id');
                                                  

    $_variadic = $session->exists('user_id', 'user_role'); \Psalm\Testing\assertType('bool', $_single);
                                                     \Psalm\Testing\assertType('bool', $_variadic);
}

function session_keep_variadic(Store $session): void
{
    // keep() returns void. Exercise all accepted call shapes.
    $session->keep();
    $session->keep('success');
    $session->keep('success', 'info', 'warning');
    $session->keep(['success', 'info']);
}
?>
