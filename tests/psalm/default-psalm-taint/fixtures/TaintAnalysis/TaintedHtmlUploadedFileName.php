<?php declare(strict_types=1);

/**
 * UploadedFile::getClientOriginalName() returns the attacker-controlled filename
 * from the multipart upload — it must be treated as a taint source.
 */
function renderUploadedFileName(\Illuminate\Http\UploadedFile $file): void {
    echo $file->getClientOriginalName(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
