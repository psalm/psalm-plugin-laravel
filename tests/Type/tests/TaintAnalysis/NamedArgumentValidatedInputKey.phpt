--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class NamedArgumentAgeRequest extends FormRequest
{
    public function rules(): array
    {
        return ['age' => 'required|integer'];
    }
}

/**
 * The key is the first parameter of `input($key = null, $default = null)`, not the first written
 * argument: a rule's escape applies to the field named by `$key` only.
 */
function key_named(NamedArgumentAgeRequest $request): void
{
    // `age` is the key even when named, so the integer rule's escape still applies
    echo $request->input(key: 'age');
}

function literal_default_written_before_key(NamedArgumentAgeRequest $request): void
{
    // A literal default is harmless wherever it is written, and `age` is still the key
    echo $request->input(default: 0, key: 'age');
}

function default_is_not_a_key(NamedArgumentAgeRequest $request): void
{
    // No key: the whole (unvalidated) input is read, so the 'age' escape must not apply
    echo $request->input(default: 'age');
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
