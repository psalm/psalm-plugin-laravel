<?php declare(strict_types=1);

/**
 * decrypt() should unescape user_secret taint — decrypted data is back to
 * plaintext and must be treated as tainted again.
 *
 * @psalm-suppress MixedAssignment, MixedArgument
 */
function renderDecryptedInput(\Illuminate\Http\Request $request): void {
    /** @var string $encryptedComment */
    $encryptedComment = $request->input('encrypted_comment');

    $encrypted = encrypt($encryptedComment);
    $decrypted = decrypt($encrypted);

    echo $decrypted; // error: TaintedHtml "Detected tainted HTML", TaintedSystemSecret "Detected tainted system secret leaking", TaintedTextWithQuotes "Detected tainted text with possible quotes", TaintedUserSecret "Detected tainted user secret leaking"
}
?>
