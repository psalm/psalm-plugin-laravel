<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Str;

// Silent calls go to a shell sink, so a report from one cannot stand in for a missing HTML report.
function str_replace_tainted_subject(Request $request): void {
    echo Str::replace('-', ' ', (string) $request->input('name')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    exec(Str::replace('-', ' ', 'a-b'));
}

function str_replace_tainted_replacement(Request $request): void {
    echo Str::replace(':name', (string) $request->input('name'), 'Hello :name'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function str_replace_tainted_search(Request $request): void {
    exec(Str::replace((string) $request->input('name'), 'b', 'abc'));
}

function str_replace_array_subject_element(Request $request, string $template): void {
    echo Str::replace([':name'], [(string) $request->input('name')], ['title' => 'Hi :name ' . $template])['title']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function str_replace_tainted_replacement_key(Request $request, string $template): void {
    exec(Str::replace([':name'], [(string) $request->input('name') => 'clean'], 'Hi :name ' . $template));
}

function tap_proxy_tainted_value(Request $request): void {
    echo tap(str((string) $request->input('name')))->upper(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function tap_callback_tainted_value(Request $request): void {
    echo tap((string) $request->input('name'), static function (): void {}); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    // Not a quoted literal: Psalm drops taint on a literal type, which would hide a shared node.
    exec(tap(PHP_VERSION, static function (): void {}));
}
?>
