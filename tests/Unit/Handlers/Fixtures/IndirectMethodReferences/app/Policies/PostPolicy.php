<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\Post;
use IndirectMethodReferencesFixture\Models\User;

/** Named nowhere: Laravel guesses it from the model. */
final class PostPolicy
{
    public function view(User $user, Post $post): bool
    {
        return $user->is($post);
    }

    private function unusedPolicyHelper(): void {}
}
