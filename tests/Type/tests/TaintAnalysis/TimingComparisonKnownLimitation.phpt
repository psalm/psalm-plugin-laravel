--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * Two accepted gaps, see "Timing-safe comparisons (CWE-208)" in docs/security.md: Psalm does not watch
 * ordering (`<`, `>`), and `user_secret` without `secret_key` is not timing-checked.
 */
function passwordHashSortsBefore(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return $user->getAuthPassword() < $given;
}

/** @psalm-taint-source user_secret */
function apiTokenMarkedUserSecretOnly(): string {
    return bin2hex(random_bytes(16));
}

function apiTokenMatches(string $given): bool {
    return apiTokenMarkedUserSecretOnly() === $given;
}
?>
--EXPECTF--
