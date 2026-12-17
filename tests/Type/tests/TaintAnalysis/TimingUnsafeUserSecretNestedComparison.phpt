--FILE--
<?php declare(strict_types=1);

/**
 * A comparison that is an operand of another expression (`&&`, `||`, `.`, `?:`, another
 * comparison) is its own sink site. Each one must report exactly once, and a literal-operand
 * comparison nested next to a leaking one must stay quiet.
 */
function andOperand(\Illuminate\Foundation\Auth\User $user, string $given, bool $flag): bool {
    $password = $user->getAuthPassword();
    return $password === $given && $flag;
}

function orOperand(\Illuminate\Foundation\Auth\User $user, string $given, bool $flag): bool {
    $password = $user->getAuthPassword();
    return $flag || $password !== $given;
}

function concatOperand(\Illuminate\Foundation\Auth\User $user, string $given): string {
    $password = $user->getAuthPassword();
    return 'ok:' . ($password === $given ? 'y' : 'n');
}

function insideComparison(\Illuminate\Foundation\Auth\User $user, string $given, string $other): bool {
    $password = $user->getAuthPassword();
    return ($password === $given) === ($other === $given);
}

function literalNextToLeak(\Illuminate\Foundation\Auth\User $user, string $given): bool {
    $password = $user->getAuthPassword();
    return $password !== '' && $password === $given;
}
?>
--EXPECTF--
TaintedUserSecret on line %d: %a
TaintedUserSecret on line %d: %a
TaintedUserSecret on line %d: %a
TaintedUserSecret on line %d: %a
TaintedUserSecret on line %d: %a
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
