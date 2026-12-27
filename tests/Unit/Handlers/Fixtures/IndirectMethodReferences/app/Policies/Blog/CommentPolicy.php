<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies\Blog;

use IndirectMethodReferencesFixture\Models\User;

class CommentPolicy
{
    public function before(User $unreadBeforeUser, string $ability): ?bool
    {
        return $ability === '' ? false : null;
    }

    public function view(User $user): bool
    {
        return $user->exists;
    }
}
