<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\User;

abstract class BasePolicy
{
    public function inheritedAbility(?User $unreadInheritedUser): bool
    {
        return true;
    }

    public function inheritedSoleAbility(User $unreadInheritedSoleUser): bool
    {
        return true;
    }
}
