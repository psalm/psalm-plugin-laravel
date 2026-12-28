<?php declare(strict_types=1);

function setHeaderByClientExtension(\Illuminate\Http\UploadedFile $file): void {
    response('OK')->header('X-Extension', $file->getClientOriginalExtension()); // error: TaintedHeader "Detected tainted header"
}
?>
