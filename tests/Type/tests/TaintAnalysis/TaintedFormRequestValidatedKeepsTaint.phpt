--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `validated()` stays tainted when the rules of one class don't describe each key of the result. */

final class ListRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array { return ['*.name' => 'required|string']; }
}

final class DeepOnlyRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array { return ['id' => 'required|integer', 'items.*.tags.*.name' => 'required|string']; }
}

final class DeepBesideSafeRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return ['lines' => 'required|array', 'lines.*.email' => 'required|email', 'lines.*.notes.*' => 'required|string'];
    }
}

final class UnreadableRulesRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        $rules = ['id' => 'required|integer'];
        $rules['name'] = 'required|string';

        return $rules;
    }
}

final class OwnValidatedRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array { return ['id' => 'required|integer']; }

    #[\Override]
    public function validated($key = null, $default = null): mixed
    {
        return $this->input();
    }
}

final class IdRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array { return ['value' => 'required|integer']; }
}

final class TextRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array { return ['value' => 'required|string']; }
}

/** @psalm-taint-sink sql $_value */
function listSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function deepOnlySink(mixed $_value): void {}
/** @psalm-taint-sink header $_value */
function deepBesideSafeSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function unreadableRulesSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function ownValidatedSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function unionSink(mixed $_value): void {}

function listOfFields(ListRequest $request): void {
    $data = $request->validated();
    listSink(array_values($data));
}

function deepOnly(DeepOnlyRequest $request): void {
    $data = $request->validated();
    deepOnlySink($data['items'] ?? null);
}

function deepBesideSafe(DeepBesideSafeRequest $request): void {
    $data = $request->validated();
    deepBesideSafeSink($data['lines']);
}

function unreadableRules(UnreadableRulesRequest $request): void {
    $data = $request->validated();
    unreadableRulesSink($data['name'] ?? null);
}

function ownValidated(OwnValidatedRequest $request): void {
    ownValidatedSink($request->validated());
}

function union(IdRequest|TextRequest $request): void {
    $data = $request->validated();
    unionSink($data['value']);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedHeader on line %d: Detected tainted header
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
