<?php declare(strict_types=1);

use Illuminate\Support\Stringable;

/**
 * A Stringable method whose result holds the string carries its taint through the chain.
 */
function showName(\Illuminate\Http\Request $request): void {
    $name = $request->str('name');

    echo $name->trim()->upper(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo $name->after('@')->limit(20); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo $name->append('!')->toString(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo $name->toHtmlString(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo $name->whenNotEmpty(fn (Stringable $s): Stringable => $s)->value(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo shout($name); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function shout(Stringable $value): string {
    return $value->upper()->value();
}
?>
