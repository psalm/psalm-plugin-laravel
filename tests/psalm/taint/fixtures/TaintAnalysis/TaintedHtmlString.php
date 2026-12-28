<?php declare(strict_types=1);

function renderBio(\Illuminate\Http\Request $request) { // error: MissingReturnType "Method renderBio does not have a return type, expecting Illuminate\Support\HtmlString"
    $bio = $request->input('bio'); // error: MixedAssignment "Unable to determine the type that $bio is being assigned to"

    return new \Illuminate\Support\HtmlString($bio); // error: MixedArgument "Argument 1 of Illuminate\Support\HtmlString::__construct cannot be mixed, expecting string", TaintedHtml "Detected tainted HTML"
}
?>
