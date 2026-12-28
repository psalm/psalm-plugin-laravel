--FILE--
<?php declare(strict_types=1);

/**
 * Known limitation (see the ProducerReturnTypeHandler docblock): after `Mail::fake()` the facade returns a
 * `MailFake`, yet `Mail::mailer()` stays typed as the concrete `Mailer`, so the check below, true at runtime,
 * is reported. The finding is the docblock variant, not `TypeDoesNotContainType`.
 */
function mailer_after_fake(): void
{
    \Illuminate\Support\Facades\Mail::fake();

    $_mailer = \Illuminate\Support\Facades\Mail::mailer();
    /** @psalm-check-type-exact $_mailer = \Illuminate\Mail\Mailer */

    if ($_mailer instanceof \Illuminate\Support\Testing\Fakes\MailFake) {
        echo 'faked';
    }
}
?>
--EXPECTF--
DocblockTypeContradiction on line %d: Cannot resolve types for $_mailer - docblock-defined type Illuminate\Mail\Mailer does not contain Illuminate\Support\Testing\Fakes\MailFake
