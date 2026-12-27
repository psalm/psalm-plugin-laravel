<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\User;

/** In the `Policies` namespace, but no policy: only the constructor is called, by the container. */
final class ServerAccess
{
    public readonly bool $allowed;

    public function __construct()
    {
        $this->allowed = true;
    }

    public function unusedAccessCheck(?User $unreadNonPolicyUser): void {}
}
