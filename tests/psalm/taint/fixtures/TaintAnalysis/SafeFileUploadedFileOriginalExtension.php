<?php declare(strict_types=1);

/**
 * Symfony UploadedFile::getClientOriginalExtension() returns an extension
 * without path separators or dots, so appending it cannot traverse a path.
 */
function readByClientExtension(\Illuminate\Http\UploadedFile $file): void {
    file_get_contents('uploads/file.' . $file->getClientOriginalExtension()); // error: TaintedSSRF "Detected tainted network request"
}
?>
