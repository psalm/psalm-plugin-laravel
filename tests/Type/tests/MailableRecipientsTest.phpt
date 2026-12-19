--FILE--
<?php declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;

function recipients(Mailable $mail): void
{
    $_from = $mail->from;
    /** @psalm-check-type-exact $_from = list<array{name: string|null, address: string}> */
    $_to = $mail->to;
    /** @psalm-check-type-exact $_to = array<array-key, array{name: string|null, address: string}> */
    $_cc = $mail->cc;
    /** @psalm-check-type-exact $_cc = array<array-key, array{name: string|null, address: string}> */
    $_bcc = $mail->bcc;
    /** @psalm-check-type-exact $_bcc = array<array-key, array{name: string|null, address: string}> */
    $_replyTo = $mail->replyTo;
    /** @psalm-check-type-exact $_replyTo = array<array-key, array{name: string|null, address: string}> */
}

final class AssignsRawAddress extends Mailable
{
    public function build(): self
    {
        $this->cc[] = ['name' => null, 'address' => 'ok@example.com'];
        $this->to = ['raw@example.com'];
        $this->bcc = array_filter($this->bcc, fn (array $r): bool => $r['address'] !== '');

        return $this;
    }
}
?>
--EXPECTF--
InvalidPropertyAssignmentValue on line %d: $this->to with declared type 'array<array-key, array{address: string, name: null|string}>' cannot be assigned type 'list{'raw@example.com'}'
