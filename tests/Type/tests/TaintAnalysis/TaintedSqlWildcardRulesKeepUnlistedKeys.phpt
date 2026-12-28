--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * `items.*.id` says nothing about the other keys of an element. The request itself still has them, and the
 * validated array has those with a rule of their own.
 */
final class LinesRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['lines' => 'required|array', 'lines.*.id' => 'required|integer'];
    }
}

/** @psalm-taint-sink sql $_value */
function inputSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function indexedInputSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function formRequestInputSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function formRequestPropertySink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function nestedWildcardSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function unreadableElementRuleSink(mixed $_value): void {}

/** @psalm-taint-sink sql $_value */
function validatedIntegersSink(mixed $_value): void {}

function input(Request $request): void {
    $request->validate(['lines.*.id' => 'required|uuid']);
    inputSink($request->input('lines'));
}

function indexedInput(Request $request): void {
    $request->validate(['lines.*.id' => 'required|uuid']);
    indexedInputSink($request->input('lines.0'));
}

function formRequestInput(LinesRequest $request): void {
    formRequestInputSink($request->input('lines'));
}

function formRequestProperty(LinesRequest $request): void {
    formRequestPropertySink($request->lines);
}

function nestedWildcard(Request $request): void {
    $data = $request->validate(['lines.*.id' => 'required|integer', 'lines.*.notes.*' => 'required|string']);
    nestedWildcardSink($data['lines'] ?? null);
}

function unreadableElementRule(Request $request, string $rule): void {
    $data = $request->validate(['lines.*.id' => 'required|integer', 'lines.*.type' => $rule]);
    unreadableElementRuleSink($data['lines'] ?? null);
}

/** Only the listed integers are left in the validated output. */
function validatedIntegers(LinesRequest $request): void {
    validatedIntegersSink($request->validated()['lines']);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
