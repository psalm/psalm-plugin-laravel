<?php

declare(strict_types=1);

namespace ViewClassifyFixture;

use Illuminate\Contracts\View\View;

/** A value that is only the `null` and `false` set aside for the comparison. */
final class NullOrFalse
{
    /** @param false|null $member */
    public function forMember(?bool $member): View
    {
        return view('member', ['member' => $member]);
    }

    /** @param false|null $member */
    public function forOptionalMember(?bool $member): View
    {
        return view('optional-member', ['member' => $member]);
    }
}
