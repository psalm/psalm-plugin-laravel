<?php declare(strict_types=1);

namespace App;

use Illuminate\Process\Factory;

/**
 * Known limitation of `@mixin PendingProcess` on Process\Factory (see the class docblock of
 * stubs/common/Process/Factory.phpstub, vimeo/psalm#14133): a PendingProcess method returning `$this`
 * is typed as the mixin host, `Factory`, though at runtime it returns the new PendingProcess.
 * Chains still resolve, because Factory forwards the next call again. A static-form call resolves through the
 * mixin too, though Macroable's `__callStatic()` throws for it at runtime.
 */
function process_factory_fluent_return(Factory $factory): void
{
    $_pending = $factory->path('/tmp');
                                                      

    $_result = $factory->path('/tmp')->env(['A' => 'b'])->run('ls'); \Psalm\Testing\assertType('Factory', $_pending);
                                                                                         

    $_static = Factory::run('ls'); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_result);
                                                                                          \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Process\\ProcessResult', $_static);
}
?>
