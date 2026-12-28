<?php declare(strict_types=1);

function showAuthor(\Illuminate\Http\Request $request) { // error: MissingReturnType "Method showAuthor does not have a return type, expecting Illuminate\Http\Response"
    $authorName = $request->input('author'); // error: MixedAssignment "Unable to determine the type that $authorName is being assigned to"
    return response($authorName); // error: MixedArgument "Argument 1 of response cannot be mixed, expecting Illuminate\Contracts\View\View|array<array-key, mixed>|null|string", TaintedHtml "Detected tainted HTML"
}
?>
