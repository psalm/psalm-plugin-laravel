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

    echo $decrypted; // error: TaintedHtml "Detected tainted HTML", TaintedSystemSecret "Detected tainted system secret leaking", TaintedTextWithQuotes "Detected tainted text with possible quotes", TaintedUserSecret "Detected tainted user secret leaking"
}
?>
