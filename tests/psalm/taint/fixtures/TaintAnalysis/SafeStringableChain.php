<?php declare(strict_types=1);

use Illuminate\Support\Str;

/**
 * Each Stringable keeps its own taint: a tainted upper() call doesn't taint another one. A result that can't hold
 * the string's characters drops the taint, like base64_encode(), and slug() removes HTML. Every line takes a fresh
 * receiver, since a call that drops the taint of a shared variable also hides it from the lines below.
 */
function showSafe(\Illuminate\Http\Request $request): void {
    $_tainted = $request->str('name')->upper();

    echo Str::of('safe')->upper();
    echo $request->str('name')->hash('sha256');
    echo $request->str('name')->toBase64();
    echo $request->str('name')->numbers();
    echo $request->str('name')->length();
    echo $request->str('name')->slug();
}

// stripTags() removes tags and keeps quotes, as strip_tags() does.
function showStripped(\Illuminate\Http\Request $request): void {
    echo '<p>' . $request->str('name')->stripTags()->value() . '</p>'; // error: TaintedTextWithQuotes
}
?>
