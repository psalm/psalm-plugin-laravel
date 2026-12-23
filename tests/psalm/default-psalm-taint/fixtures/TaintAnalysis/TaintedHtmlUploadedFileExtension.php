<?php declare(strict_types=1);

/**
 * UploadedFile::getClientOriginalExtension() returns the attacker-controlled extension
 * from the multipart upload — it must be treated as a taint source.
 */
function renderUploadedFileExtension(\Illuminate\Http\UploadedFile $file): void {
    echo $file->getClientOriginalExtension(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
