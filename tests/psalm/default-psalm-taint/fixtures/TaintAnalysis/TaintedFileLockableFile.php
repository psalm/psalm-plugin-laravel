<?php declare(strict_types=1);

function openLockableFile(\Illuminate\Http\Request $request): void {
    new \Illuminate\Filesystem\LockableFile($request->input('path'), 'r'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\LockableFile::__construct cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}
?>
