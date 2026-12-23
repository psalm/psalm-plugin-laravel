<?php
// psalm-tester: requires laravel/framework >=13.0.0
declare(strict_types=1);

/**
 * Laravel declares get() itself, and Symfony 8 no longer has it to inherit a source from. It returns
 * a request attribute, a query parameter or a body field. Laravel 13 deprecates it.
 */
function search(\Illuminate\Http\Request $request): void {
    echo (string) $request->get('q'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes", DeprecatedMethod "The method Illuminate\Http\Request::get has been marked as deprecated"
}
?>
