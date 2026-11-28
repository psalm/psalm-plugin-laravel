--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * Encrypter::decryptString() should unescape user_secret taint — decrypted data
 * is back to plaintext and must be treated as tainted again.
 *
 * Tests the class-level Encrypter taint contract set by EncrypterTaintHandler (not the global decrypt() helper).
 */
function renderDecryptedToken(\Illuminate\Http\Request $request, \Illuminate\Encryption\Encrypter $encrypter): void {
    /** @var string $token */
    $token = $request->input('api_token');

    $encrypted = $encrypter->encryptString($token);
    $decrypted = $encrypter->decryptString($encrypted);

    echo $decrypted;
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedSystemSecret on line %d: Detected tainted system secret leaking
TaintedSystemSecret on line %d: Detected tainted system secret leaking
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedUserSecret on line %d: Detected tainted user secret leaking
TaintedUserSecret on line %d: Detected tainted user secret leaking
