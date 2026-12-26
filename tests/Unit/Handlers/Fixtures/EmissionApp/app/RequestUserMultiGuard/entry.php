<?php

declare(strict_types=1);

namespace RequestUserFixture;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

final class Admin extends User {}

final class Member extends User {}

// config/auth.php configures the default guard `web` (Admin) and the guard `member` (Member).

function without_a_guard(Request $request): string
{
    $user = $request->user();

    if ($user instanceof Member) {
        return 'member';
    }

    return 'other';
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
    $user = $request->user('web');

    if ($user instanceof Member) { // flagged
        return 'member';
    }

    return 'other';
}
