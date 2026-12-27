<?php

declare(strict_types=1);

namespace ViewContractFixture;

use Illuminate\Mail\Mailable;

/** Each method adds data the `view()` chain does not show, so its key set is open. */
final class MailableOpenChain extends Mailable
{
    public function separateStatement(): self
    {
        $this->with('total', 1);

        return $this->view('mail-separate-with');
    }

    public function magicWith(): self
    {
        $this->withTotal(1);

        return $this->view('mail-magic-with');
    }

    public function withBeforeView(): self
    {
        // The passed key is still type-checked.
        return $this->with('name', 'Ada')->view('mail-with-before', ['count' => 'two']);
    }
}
