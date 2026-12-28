--FILE--
<?php declare(strict_types=1);

// MailManager::mailer() is narrowed to the concrete Mailer on the manager, the facade and the
// root alias, but never on a value typed by a Mail contract.

$_mailer = \Illuminate\Support\Facades\Mail::mailer();
/** @psalm-check-type-exact $_mailer = \Illuminate\Mail\Mailer */

$_namedMailer = \Illuminate\Support\Facades\Mail::mailer('smtp');
/** @psalm-check-type-exact $_namedMailer = \Illuminate\Mail\Mailer */

$_aliasMailer = \Mail::mailer();
/** @psalm-check-type-exact $_aliasMailer = \Illuminate\Mail\Mailer */

$_transport = \Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport();
/** @psalm-check-type-exact $_transport = \Symfony\Component\Mailer\Transport\TransportInterface */

function _diManager(\Illuminate\Mail\MailManager $manager): void {
    $_managerMailer = $manager->mailer();
    /** @psalm-check-type-exact $_managerMailer = \Illuminate\Mail\Mailer */
}

function _bareContracts(\Illuminate\Contracts\Mail\Mailer $mailer, \Illuminate\Contracts\Mail\Factory $factory): void {
    $mailer->getSymfonyTransport();
    $factory->mailer()->getSymfonyTransport();
}

\Illuminate\Support\Facades\Mail::mailer(42);
\Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransprot();

// Mail::fake() swaps in a MailFake, so the check must not be a certain (non-docblock) contradiction.
$_isFake = \Illuminate\Support\Facades\Mail::mailer() instanceof \Illuminate\Support\Testing\Fakes\MailFake;
?>
--EXPECTF--
UndefinedInterfaceMethod on line %d: Method Illuminate\Contracts\Mail\Mailer::getSymfonyTransport does not exist
UndefinedInterfaceMethod on line %d: Method Illuminate\Contracts\Mail\Mailer::getSymfonyTransport does not exist
InvalidArgument on line %d: %s
UndefinedMagicMethod on line %d: Magic method Illuminate\Mail\Mailer::getsymfonytransprot does not exist
DocblockTypeContradiction on line %d: Docblock type Illuminate\Mail\Mailer does not contain Illuminate\Support\Testing\Fakes\MailFake
