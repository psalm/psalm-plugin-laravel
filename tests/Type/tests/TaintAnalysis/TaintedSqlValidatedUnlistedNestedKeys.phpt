--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

// The form request is read by key: Psalm 6 drops the stub source of `$data = $request->validated()`.

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/** A parent without a plain `array` rule is returned whole, so integer child rules don't clear it. */
final class UnlistedProfileRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['profile' => 'required', 'profile.id' => 'required|integer'];
    }
}

final class UnlistedLinesRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['lines' => 'required', 'lines.*.id' => 'required|integer'];
    }
}

/** @psalm-taint-sink sql $_value */
function formParentSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function formUnlistedKeySink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function formWildcardSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function inlineParentSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function inlineUnlistedKeySink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function inlineWildcardSink(mixed $_value): void {}

function formParent(UnlistedProfileRequest $request): void {
    formParentSink($request->validated('profile'));
}

function formUnlistedKey(UnlistedProfileRequest $request): void {
    formUnlistedKeySink($request->validated('profile.note'));
}

function formWildcard(UnlistedLinesRequest $request): void {
    formWildcardSink($request->validated('lines'));
}

function inlineParent(Request $request): void {
    $data = $request->validate(['profile' => 'required', 'profile.id' => 'required|integer']);
    inlineParentSink($data['profile']);
}

function inlineUnlistedKey(Request $request): void {
    $data = $request->validate(['profile' => 'required', 'profile.id' => 'required|integer']);
    inlineUnlistedKeySink($data['profile']['note'] ?? null);
}

function inlineWildcard(Request $request): void {
    $data = $request->validate(['lines' => 'required', 'lines.*.id' => 'required|integer']);
    inlineWildcardSink($data['lines']);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
