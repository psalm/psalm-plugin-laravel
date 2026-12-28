<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

use IndirectMethodReferencesFixture\Models\Post;
use IndirectMethodReferencesFixture\Models\User;

/** Named nowhere: Laravel guesses it from the model. */
final class PostPolicy
{
    public function __construct(?ServerAccess $unreadConstructorAccess) {}

    public function view(User $user, Post $post): bool
    {
        return $user->is($post);
    }

    public function viewAny(User $unreadOnlyUser): bool
    {
        return true;
    }

    public function viewTrashed(?User $unreadNullableUser): bool
    {
        return true;
    }

    public function restore($unreadDefaultUser = null): bool
    {
        return true;
    }

    public function update(User $unreadFinalUser, Post $post): bool
    {
        return $post->exists;
    }

    public function delete(User $user, Post $unreadLaterPost): bool
    {
        return $user->exists && $this->allowsAll($user);
    }

    private function allowsAll(?User $unreadPrivateUser): bool
    {
        return true;
    }

    private function unusedPolicyHelper(): void {}
}
