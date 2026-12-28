<?php
// psalm-tester: requires laravel/framework >=13.40.0
declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\ValidatedInput;

// The 13.40 stubs that add `$strict` restate the str()/string() taint source.

function request_strict_str(Request $request): void
{
    echo $request->str('name', null, true); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/** @param ValidatedInput<\Illuminate\Foundation\Http\FormRequest> $input */
function validated_input_strict_string(ValidatedInput $input): void
{
    echo $input->string('name', null, true); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
