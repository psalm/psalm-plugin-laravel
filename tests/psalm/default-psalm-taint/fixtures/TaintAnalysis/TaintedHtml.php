<?php declare(strict_types=1);

function renderComment(\Illuminate\Http\Request $request) { // error: MissingReturnType "Method renderComment does not have a return type, expecting Illuminate\Http\Response"
    $comment = $request->input('comment'); // error: MixedAssignment "Unable to determine the type that $comment is being assigned to"

    return new \Illuminate\Http\Response($comment); // error: TaintedHtml "Detected tainted HTML"
}
?>
