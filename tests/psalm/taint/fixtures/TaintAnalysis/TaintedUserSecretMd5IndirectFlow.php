<?php declare(strict_types=1);

/**
 * Indirect-flow case: the user_secret taint is laundered through a local
 * variable and a helper method before reaching md5(). Psalm must still
 * trace the flow and emit TaintedUserSecret at the md5() call site.
 */
final class LegacyPasswordHasher
{
    public function digest(#[\SensitiveParameter] string $password): string
    {
        $normalised = strtolower(trim($password));

        return md5($normalised); // error: WeakHash "md5() hashes with a weak algorithm: use hash() with a SHA-2 or SHA-3 one, password_hash() for passwords, or xxh3 where only speed matters", TaintedUserSecret "Detected tainted user secret leaking"
    }
}

function hashViaHelper(\Illuminate\Foundation\Auth\User $user): string {
    $password = $user->getAuthPassword();

    return (new LegacyPasswordHasher())->digest($password);
}
?>
