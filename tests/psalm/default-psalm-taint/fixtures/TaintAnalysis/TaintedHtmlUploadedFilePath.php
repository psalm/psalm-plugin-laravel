<?php declare(strict_types=1);

/**
 * UploadedFile::getClientOriginalPath() returns the attacker-controlled path
 * from webkitdirectory uploads — it must be treated as a taint source.
 */
function renderUploadedFilePath(\Illuminate\Http\UploadedFile $file): void {
    echo $file->getClientOriginalPath(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
