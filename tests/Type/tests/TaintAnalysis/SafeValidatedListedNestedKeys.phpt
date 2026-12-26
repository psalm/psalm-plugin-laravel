--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/** A parent with a plain `array` rule returns the listed children only. */
final class ListedProfileRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required|array', 'profile.id' => 'required|integer'];
    }
}

/** @psalm-taint-sink sql $_value */
function formSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function inlineSink(mixed $_value): void {}

function form(ListedProfileRequest $request): void {
    $data = $request->validated();
    formSink($data['profile']);
}

function inline(Request $request): void {
    $data = $request->validate(['profile' => 'required|array', 'profile.id' => 'required|integer']);
    inlineSink($data['profile']);
}
?>
--EXPECTF--
