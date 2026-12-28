<?php

declare(strict_types=1);

namespace RequestUserFixture;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

final class Admin extends User {}

final class Member extends User {}

final class NotAuthenticatable {}

// config/auth.php configures the default guard `admin` (Admin), the guard `member` (Member) and the guard
// `legacy`, whose model (NotAuthenticatable) no guard can return. It has no `web` guard, so Laravel merges
// its own one, whose model `App\Models\User` does not exist here.

function without_a_guard(Request $request): string
{
    $user = $request->user();

    if ($user instanceof Member) {
        return 'member';
    }

    return 'other';
}

function a_method_of_the_user(Request $request): mixed
{
    return $request->user()?->getAuthIdentifier();
}

function with_a_literal_null_guard(Request $request): string
{
    $user = $request->user(null);

    if ($user instanceof Member) {
        return 'member';
    }

    return 'other';
}

function with_an_explicit_guard(Request $request): string
{
    $user = $request->user('admin');

    if ($user instanceof Member) { // flagged
        return 'member';
    }

    return 'other';
}
