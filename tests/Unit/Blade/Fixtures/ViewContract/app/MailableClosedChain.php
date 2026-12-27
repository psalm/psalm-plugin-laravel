<?php

declare(strict_types=1);

namespace ViewContractFixture;

use Illuminate\Mail\Mailable;

final class MailableClosedChain extends Mailable
{
    public function build(): self
    {
        return $this->view('mail-closed-chain')->with('name', 'Ada');
    }

    public function other(): void
    {
        // Another method's with() does not open build()'s key set.
        $this->with('total', 1);
    }
}
