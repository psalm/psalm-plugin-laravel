--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Each field of the array from `validated()` carries the escape of its own rule. */
final class StoreAuthorRequest extends FormRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'email' => 'required|email',
            'id' => 'required|uuid',
            'name' => 'required|string',
        ];
    }
}

/** @psalm-taint-sink header $_value */
function emailSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function uuidSink(string $_value): void {}
/** @psalm-taint-sink header $_value */
function nameSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function emailSqlSink(string $_value): void {}

function store(StoreAuthorRequest $request): void {
    $data = $request->validated();

    emailSink($data['email']);
    uuidSink($data['id']);
    nameSink($data['name']);
    emailSqlSink($data['email']);
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
TaintedSql on line %d: Detected tainted SQL
