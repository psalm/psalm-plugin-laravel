<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\User;

trait ServerAbilities
{
    public function traitAbility(User $unreadTraitUser, string $flag): bool
    {
        return $flag !== '';
    }

    public function traitSoleAbility(User $unreadTraitSoleUser): bool
    {
        return true;
    }
}
