<?php declare(strict_types=1);

namespace App;

use Illuminate\Routing\PendingResourceRegistration;

/**
 * PendingResourceRegistration::only() / except() accept variadic method names
 * via func_get_args() — mirrors the existing PendingSingletonResourceRegistration
 * stub behaviour.
 */
function resource_only_variadic(PendingResourceRegistration $reg): void
{
    $_variadic = $reg->only('show', 'edit', 'update');
                                                                           

    $_array = $reg->only(['show', 'edit']); \Psalm\Testing\assertType('PendingResourceRegistration', $_variadic);
                                                                        

    $_single = $reg->only('show'); \Psalm\Testing\assertType('PendingResourceRegistration', $_array);
                                                                          \Psalm\Testing\assertType('PendingResourceRegistration', $_single);
}

function resource_except_variadic(PendingResourceRegistration $reg): void
{
    $_variadic = $reg->except('destroy', 'update');
                                                                           

    $_array = $reg->except(['destroy']); \Psalm\Testing\assertType('PendingResourceRegistration', $_variadic);
                                                                        

    $_single = $reg->except('destroy'); \Psalm\Testing\assertType('PendingResourceRegistration', $_array);
                                                                          \Psalm\Testing\assertType('PendingResourceRegistration', $_single);
}
?>
