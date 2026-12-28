<?php declare(strict_types=1);

function includeByClientExtension(\Illuminate\Http\UploadedFile $file): void {
    /** @psalm-suppress UnresolvableInclude */
    include $file->getClientOriginalExtension() . '.php'; // error: TaintedInclude "Detected tainted code passed to include or similar"
}
?>
