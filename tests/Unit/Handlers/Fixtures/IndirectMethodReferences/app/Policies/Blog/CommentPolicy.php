<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies\Blog;

use IndirectMethodReferencesFixture\Models\User;

final class CommentPolicy
{
    public function view(User $user): bool
    {
        return $user->exists;
    }
}
