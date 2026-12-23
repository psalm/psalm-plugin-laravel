<?php declare(strict_types=1);

/**
 * UploadedFile::getContent() (the Symfony File parent API) returns the same
 * raw attacker-controlled bytes as Laravel's get(), so it is a taint source
 * too. Echoing the contents is tainted HTML. Guards the source added for
 * issue #1134 (the contents accessor the file() fix relies on).
 */
function renderUploadGetContent(\Illuminate\Http\UploadedFile $file): void {
    echo $file->getContent(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
