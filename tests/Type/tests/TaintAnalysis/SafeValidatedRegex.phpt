--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * A `regex:` rule of a validated field removes the taints its anchored pattern excludes, as it does with
 * Validator::make().
 */
final class ShowVersionRequest extends \Illuminate\Foundation\Http\FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['version' => 'required|string|regex:/^[a-z]+$/'];
    }
}

function showFromFormRequest(ShowVersionRequest $request): void {
    echo $request->validated('version');
}

function showFromInlineValidate(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => 'required|string|regex:/^[a-z]+$/']);
    echo $data['version'];
}

/** `D` rejects the trailing newline `$` alone accepts */
function sendVersionHeader(\Illuminate\Http\Request $request): void {
    $data = $request->validate(['version' => ['required', 'regex:/^(a|b)[a-z]*$/D']]);
    header('X-Version: ' . (string) $data['version']);
}
?>
--EXPECTF--
