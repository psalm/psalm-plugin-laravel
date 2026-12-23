<?php declare(strict_types=1);

/**
 * Laravel's secrets carry the taint Psalm's own CWE-208 check follows: each comparison is reported exactly once.
 */
function passwordHashMatches(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return $user->getAuthPassword() === $given; // error: TaintedTimingComparison "Detected the secret of"
}

function rememberTokenMatches(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return $user->getRememberToken() === $given; // error: TaintedTimingComparison "Detected the secret of"
}

function decryptedValueMatches(string $payload, string $given): bool {
    return decrypt($payload) === $given; // error: TaintedTimingComparison "Detected the secret of"
}

function passwordHashMatchesByStrcmp(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return strcmp($user->getAuthPassword(), $given) === 0; // error: TaintedTimingComparison "Detected the secret of"
}
?>
