<?php declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use function Psalm\Testing\assertType;

function recipients(Mailable $mail): void
{
    $_from = $mail->from;
    $_to = $mail->to;
    assertType('list<array{name: string|null, address: string}>', $_from);
    $_cc = $mail->cc;
    assertType('array<array-key, array{name: string|null, address: string}>', $_to);
    $_bcc = $mail->bcc;
    assertType('array<array-key, array{name: string|null, address: string}>', $_cc);
    $_replyTo = $mail->replyTo;
    assertType('array<array-key, array{name: string|null, address: string}>', $_bcc);
    assertType('array<array-key, array{name: string|null, address: string}>', $_replyTo);
}

final class AssignsRawAddress extends Mailable
{
    public function build(): self
    {
        $this->cc[] = ['name' => null, 'address' => 'ok@example.com'];
        $this->to = ['raw@example.com']; // error: InvalidPropertyAssignmentValue "$this->to with declared type 'array<array-key, array{address: string, name: null|string}>' cannot be assigned type 'list{'raw@example.com'}'"
        $this->bcc = array_filter($this->bcc, fn (array $r): bool => $r['address'] !== '');

        return $this;
    }
}
?>
