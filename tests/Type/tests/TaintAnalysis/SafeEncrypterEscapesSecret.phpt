--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * Encrypter::encryptString() should escape user_secret taint — encrypted data
 * is no longer a plaintext secret that can be leaked.
 *
 * Tests the class-level Encrypter taint contract set by EncrypterTaintHandler (not the global encrypt() helper).
 */
function storeEncryptedToken(\Illuminate\Http\Request $request, \Illuminate\Encryption\Encrypter $encrypter): void {
    /** @var string $token */
    $token = $request->input('api_token');

    $encrypted = $encrypter->encryptString($token);

    file_put_contents('/tmp/safe.txt', $encrypted);
}

/** Ciphertext is no secret to compare either: the escape covers `secret_key` too. */
function encryptedPasswordHashMatches(
    \Illuminate\Encryption\Encrypter $encrypter,
    \Illuminate\Foundation\Auth\User $user,
    string $given,
): bool {
    return $encrypter->encryptString($user->getAuthPassword()) === $given;
}
?>
--EXPECTF--
