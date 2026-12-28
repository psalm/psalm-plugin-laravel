<?php declare(strict_types=1);

/**
 * Filesystem methods that accept a user-controlled path
 * are file-taint sinks — an attacker could read, overwrite,
 * delete, or traverse the filesystem via path traversal.
 */

function fsGet(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->get($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::get cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsRelativeLink(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->relativeLink($request->input('target'), $request->input('link')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::relativeLink cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\Filesystem::relativeLink cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsType(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->type($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::type cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsMimeType(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->mimeType($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::mimeType cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsGuessExtension(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->guessExtension($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::guessExtension cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsHasSameHash(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->hasSameHash($request->input('first'), $request->input('second')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::hasSameHash cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\Filesystem::hasSameHash cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsSize(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->size($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::size cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsLastModified(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->lastModified($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::lastModified cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsGlob(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->glob($request->input('pattern')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::glob cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsFiles(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->files($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::files cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsAllFiles(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->allFiles($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::allFiles cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsDirectories(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->directories($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::directories cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsAllDirectories(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->allDirectories($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::allDirectories cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsEnsureDirectoryExists(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->ensureDirectoryExists($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::ensureDirectoryExists cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsMoveDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->moveDirectory($request->input('from'), $request->input('to')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::moveDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\Filesystem::moveDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsCopyDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->copyDirectory($request->input('dir'), $request->input('dest')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::copyDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\Filesystem::copyDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsDeleteDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->deleteDirectory($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::deleteDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsDeleteDirectories(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->deleteDirectories($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::deleteDirectories cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function fsCleanDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\Filesystem $fs): void {
    $fs->cleanDirectory($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\Filesystem::cleanDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}
?>
