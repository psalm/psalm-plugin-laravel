<?php declare(strict_types=1);

namespace App;

use Illuminate\Pipeline\Pipeline;

/**
 * Pipeline::through() and ::pipe() branch on is_array($pipes) and fall back to
 * func_get_args() — so variadic pipe arguments are valid.
 */
function pipeline_through_variadic(Pipeline $pipeline): void
{
    $_single = $pipeline->through('auth');
                                                      

    $_variadic = $pipeline->through('auth', 'throttle:60,1', 'verified'); \Psalm\Testing\assertType('Pipeline', $_single);
                                                        

    $_array = $pipeline->through(['auth', 'throttle:60,1']); \Psalm\Testing\assertType('Pipeline', $_variadic);
                                                      \Psalm\Testing\assertType('Pipeline', $_array);
}

function pipeline_pipe_variadic(Pipeline $pipeline): void
{
    $_single = $pipeline->pipe('middleware');
                                                      

    $_variadic = $pipeline->pipe('auth', 'throttle:60,1'); \Psalm\Testing\assertType('Pipeline', $_single);
                                                        

    $_array = $pipeline->pipe(['auth', 'throttle:60,1']); \Psalm\Testing\assertType('Pipeline', $_variadic);
                                                      \Psalm\Testing\assertType('Pipeline', $_array);
}
?>
