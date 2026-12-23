<?php declare(strict_types=1);

/**
 * A rule of another key, or none restricting the characters, doesn't validate the value for HTML.
 */
function showAgent(\Illuminate\Http\Request $request): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = \Illuminate\Support\Facades\Validator::make(
        ['agent' => $agent],
        ['agent' => 'required|string', 'name' => ['regex:#^[a-z]+$#']],
    );
    if ($validator->fails()) {
        return;
    }
    echo $agent; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
