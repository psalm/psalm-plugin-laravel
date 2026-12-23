<?php declare(strict_types=1);

/**
 * UploadedFile::get() returns the raw contents of the uploaded file —
 * it must be treated as a taint source.
 */
function renderUploadedFileContents(\Illuminate\Http\UploadedFile $file): void {
    echo $file->get(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
