<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

/**
 * Known limitation (see the ProducerReturnTypeHandler docblock): after `Mail::fake()` the facade returns a
 * `MailFake`, yet `Mail::mailer()` stays typed as the concrete `Mailer`, so the check below, true at runtime,
 * is reported. The finding is the docblock variant, not `TypeDoesNotContainType`.
 */
function mailer_after_fake(): void
{
    \Illuminate\Support\Facades\Mail::fake();

    $_mailer = \Illuminate\Support\Facades\Mail::mailer();

    if ($_mailer instanceof \Illuminate\Support\Testing\Fakes\MailFake) { // error: DocblockTypeContradiction "Cannot resolve types for $_mailer - docblock-defined type Illuminate\Mail\Mailer does not contain Illuminate\Support\Testing\Fakes\MailFake"
        echo 'faked';
    }
    assertType('\\Illuminate\\Mail\\Mailer', $_mailer);
}
?>
