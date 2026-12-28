<?php declare(strict_types=1);

/**
 * hash_equals() performs constant-time comparison, so secret-tainted
 * operands must not be reported.
 */
function compareSecretSafely(\Illuminate\Foundation\Auth\User $user, string $expected): bool {
    $password = $user->getAuthPassword();
    return hash_equals($password, $expected);
}
?>
