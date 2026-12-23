<?php declare(strict_types=1);

/**
 * UploadedFile::getClientMimeType() returns the attacker-controlled Content-Type
 * from the multipart upload — it must be treated as a taint source.
 */
function renderUploadedFileMimeType(\Illuminate\Http\UploadedFile $file): void {
    echo $file->getClientMimeType(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
