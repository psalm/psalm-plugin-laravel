--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * Laravel's secrets carry the taint Psalm's own CWE-208 check follows: each comparison is reported exactly once.
 */
function passwordHashMatches(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return $user->getAuthPassword() === $given;
}

function rememberTokenMatches(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return $user->getRememberToken() === $given;
}

function decryptedValueMatches(string $payload, string $given): bool {
    return decrypt($payload) === $given;
}

function passwordHashMatchesByStrcmp(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    return strcmp($user->getAuthPassword(), $given) === 0;
}
?>
--EXPECTF--
TaintedTimingComparison on line %d: Detected the secret of %s
TaintedTimingComparison on line %d: Detected the secret of %s
TaintedTimingComparison on line %d: Detected the secret of %s
TaintedTimingComparison on line %d: Detected the secret of %s
