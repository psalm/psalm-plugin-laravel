--FILE--
<?php declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ExampleMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * Create a new message instance.
     * @return void
     */
    public function __construct(public string $title)
    {
        //
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.example',
        );
    }

    /**
     * Get the attachments for the message.
     * @return array
     */
    public function attachments(): array
    {
        return [];
    }
}

/**
 * Legacy build()-style mailable.
 *
 * Type smoke fixture: `findUnusedCode` is off here, IndirectMethodReferencesTest covers dead code.
 */
class LegacyExampleMail extends Mailable
{
    public function __construct() {}

    /** @return $this */
    public function build()
    {
        return $this->view('emails.legacy');
    }
}

/**
 * A `protected function build()` cannot be reached by `Container::call([$this, 'build'])` from
 * BoundMethod's scope. IndirectMethodReferencesTest checks that dead-code search reports it.
 */
class ProtectedBuildMail extends Mailable
{
    public function __construct() {}

    /** @return $this */
    protected function build()
    {
        return $this->view('emails.bad');
    }
}
?>
--EXPECTF--
