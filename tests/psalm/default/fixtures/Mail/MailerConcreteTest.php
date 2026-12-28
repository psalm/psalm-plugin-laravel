<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

// MailManager::mailer() is narrowed to the concrete Mailer on the manager, the facade and the
// root alias, but never on a value typed by a Mail contract.

$_mailer = \Illuminate\Support\Facades\Mail::mailer();

$_namedMailer = \Illuminate\Support\Facades\Mail::mailer('smtp');
assertType('\\Illuminate\\Mail\\Mailer', $_mailer);

$_aliasMailer = \Mail::mailer();
assertType('\\Illuminate\\Mail\\Mailer', $_namedMailer);

$_transport = \Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport();
assertType('\\Illuminate\\Mail\\Mailer', $_aliasMailer);

function _diManager(\Illuminate\Mail\MailManager $manager): void {
    $_managerMailer = $manager->mailer();
    assertType('\\Illuminate\\Mail\\Mailer', $_managerMailer);
}
assertType('\\Symfony\\Component\\Mailer\\Transport\\TransportInterface', $_transport);

function _bareContracts(\Illuminate\Contracts\Mail\Mailer $mailer, \Illuminate\Contracts\Mail\Factory $factory): void {
    $mailer->getSymfonyTransport(); // error: UndefinedInterfaceMethod "Method Illuminate\Contracts\Mail\Mailer::getSymfonyTransport does not exist"
    $factory->mailer()->getSymfonyTransport(); // error: UndefinedInterfaceMethod "Method Illuminate\Contracts\Mail\Mailer::getSymfonyTransport does not exist"
}

\Illuminate\Support\Facades\Mail::mailer(42); // error: InvalidArgument
\Illuminate\Support\Facades\Mail::mailer()->noSuchMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Mail\Mailer::nosuchmethod does not exist"
?>
