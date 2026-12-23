<?php declare(strict_types=1);

/**
 * Neither the handler nor core may strip a taint on the enclosing function's other return paths:
 * the call takes the raw `return $a;` path, so both html and has_quotes reach the echo.
 */
function first(string $a, bool $b): string|false {
    if ($b) {
        return json_encode($a, 15);
    }

    return $a;
}

function render(\Illuminate\Http\Request $request): void {
    echo first((string) $request->input('v'), false); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
