--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('13.40.0');
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

final class StrictStringAgeRequest extends FormRequest
{
    public function rules(): array
    {
        return ['age' => 'required|integer'];
    }
}

/**
 * Laravel 13.40+ `string($key, $default = null, $strict = false)` (and `str()`): `$strict` only swaps a
 * non-scalar value for the default, so the field's rule escape still applies whether the default is omitted
 * (`strict: true`) or written positionally before it.
 */
function form_request_strict(StrictStringAgeRequest $request): void
{
    echo $request->string('age', strict: true);
    echo $request->str('age', strict: true);
    echo $request->string('age', null, true);
}

function inline_validate_strict(Request $request): void
{
    $request->validate(['age' => 'required|integer']);

    echo $request->string('age', strict: true);

    $bound = $request->str('age', strict: true);
    echo $bound;
}

function strict_is_not_a_default(StrictStringAgeRequest $request): void
{
    // `strict` does not make a non-literal default harmless: the default's own taint still reaches the sink
    echo $request->string('age', $request->header('X-Age'), strict: true);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
