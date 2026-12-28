<?php declare(strict_types=1);

/**
 * ResponseFactory::download() and ::file() accept a file path —
 * user-controlled paths enable arbitrary file read/download.
 */

function responseDownload(\Illuminate\Http\Request $request, \Illuminate\Routing\ResponseFactory $response): void {
    $response->download($request->input('file')); // error: MixedArgument "Argument 1 of Illuminate\Routing\ResponseFactory::download cannot be mixed, expecting SplFileInfo|string", TaintedFile "Detected tainted file handling"
}

function responseFile(\Illuminate\Http\Request $request, \Illuminate\Routing\ResponseFactory $response): void {
    $response->file($request->input('file')); // error: MixedArgument "Argument 1 of Illuminate\Routing\ResponseFactory::file cannot be mixed, expecting SplFileInfo|string", TaintedFile "Detected tainted file handling"
}
?>
