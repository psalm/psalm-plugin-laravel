<?php declare(strict_types=1);

/**
 * FilesystemAdapter methods that accept a user-controlled path
 * are file-taint sinks — an attacker could read, overwrite, or
 * delete arbitrary files via path traversal.
 */

function storageGet(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->get($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::get cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storagePut(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->put($request->input('path'), 'contents'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::put cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageDownload(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->download($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::download cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageDelete(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->delete($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::delete cannot be mixed, expecting array<array-key, mixed>|string", TaintedFile "Detected tainted file handling"
}

function storageCopy(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->copy($request->input('from'), $request->input('to')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::copy cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\FilesystemAdapter::copy cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageMove(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->move($request->input('from'), $request->input('to')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::move cannot be mixed, expecting string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 2 of Illuminate\Filesystem\FilesystemAdapter::move cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageMakeDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->makeDirectory($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::makeDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageDeleteDirectory(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->deleteDirectory($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::deleteDirectory cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageJson(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->json($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::json cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageResponse(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->response($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::response cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageServe(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->serve($request, $request->input('path')); // error: MixedArgument "Argument 2 of Illuminate\Filesystem\FilesystemAdapter::serve cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storagePutFile(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->putFile($request->input('path'), 'file'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::putFile cannot be mixed, expecting Illuminate\Http\File|Illuminate\Http\UploadedFile|string", TaintedFile "Detected tainted file handling"
}

function storagePutFileAs(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->putFileAs($request->input('path'), 'file', $request->input('name')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::putFileAs cannot be mixed, expecting Illuminate\Http\File|Illuminate\Http\UploadedFile|string", TaintedFile "Detected tainted file handling", MixedArgument "Argument 3 of Illuminate\Filesystem\FilesystemAdapter::putFileAs cannot be mixed, expecting array<array-key, mixed>|null|string", TaintedFile "Detected tainted file handling"
}

function storagePrepend(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->prepend($request->input('path'), 'data'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::prepend cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageAppend(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->append($request->input('path'), 'data'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::append cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageReadStream(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->readStream($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::readStream cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageWriteStream(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $stream = tmpfile();
    assert($stream !== false);
    $fs->writeStream($request->input('path'), $stream); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::writeStream cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageTemporaryUploadUrl(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->temporaryUploadUrl($request->input('path'), new \DateTimeImmutable('+1 hour')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::temporaryUploadUrl cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageGetVisibility(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->getVisibility($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::getVisibility cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageSetVisibility(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->setVisibility($request->input('path'), 'public'); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::setVisibility cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageSize(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->size($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::size cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageChecksum(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->checksum($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::checksum cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageMimeType(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->mimeType($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::mimeType cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageLastModified(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->lastModified($request->input('path')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::lastModified cannot be mixed, expecting string", TaintedFile "Detected tainted file handling"
}

function storageFiles(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->files($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::files cannot be mixed, expecting null|string", TaintedFile "Detected tainted file handling"
}

function storageAllFiles(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->allFiles($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::allFiles cannot be mixed, expecting null|string", TaintedFile "Detected tainted file handling"
}

function storageDirectories(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->directories($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::directories cannot be mixed, expecting null|string", TaintedFile "Detected tainted file handling"
}

function storageAllDirectories(\Illuminate\Http\Request $request, \Illuminate\Filesystem\FilesystemAdapter $fs): void {
    $fs->allDirectories($request->input('dir')); // error: MixedArgument "Argument 1 of Illuminate\Filesystem\FilesystemAdapter::allDirectories cannot be mixed, expecting null|string", TaintedFile "Detected tainted file handling"
}
?>
