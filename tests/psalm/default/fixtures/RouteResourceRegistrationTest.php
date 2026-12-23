<?php declare(strict_types=1);

namespace App;

use Illuminate\Routing\PendingSingletonResourceRegistration;

// Regression: both only() and except() accept variadic method names via func_get_args(),
// e.g. `$router->singleton(...)->except('show', 'destroy')`.
function only_variadic(PendingSingletonResourceRegistration $reg): void
{
    $_a = $reg->only('show', 'destroy');
                                                                                                 

    $_b = $reg->only(['show']); \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_a);
                                                                                                 

    $_c = $reg->only('show'); \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_b);
                                                                                                  \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_c);
}

function except_variadic(PendingSingletonResourceRegistration $reg): void
{
    $_a = $reg->except('show', 'destroy');
                                                                                                 

    $_b = $reg->except(['show']); \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_a);
                                                                                                 

    $_c = $reg->except('show'); \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_b);
                                                                                                  \Psalm\Testing\assertType('\\Illuminate\\Routing\\PendingSingletonResourceRegistration', $_c);
}
?>
