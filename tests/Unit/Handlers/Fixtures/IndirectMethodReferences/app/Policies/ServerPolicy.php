<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\User;

/** Registered with `Gate::policy()`. */
final class ServerPolicy extends BasePolicy
{
    use ServerAbilities;

    public function __construct(private readonly ServerAccess $access) {}

    public function before(User $user, string $ability): ?bool
    {
        return $user->exists && $ability !== '' ? null : false;
    }

    public function manageEnvironment(User $user): bool
    {
        return $this->access->allowed && $user->exists;
    }
}
