--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/** The array from `validate()` stays request input however it is read. Each sink is its own function. */

/** @psalm-taint-sink sql $_value */
function assignedSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function destructuredSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function foreachSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function helperSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function nestedSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function dynamicRulesSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function spreadRulesSink(mixed $_value): void {}

function assigned(Request $request): void {
    $data = $request->validate(['body' => 'required|string']);
    assignedSink($data['body']);
}

function destructured(Request $request): void {
    ['body' => $body] = $request->validate(['body' => 'required|string']);
    destructuredSink($body);
}

function iterated(Request $request): void {
    foreach ($request->validate(['body' => 'required|string']) as $value) {
        foreachSink($value);
    }
}

function helper(): void {
    $data = request()->validate(['body' => 'required|string']);
    helperSink($data['body']);
}

function nested(Request $request): void {
    $data = $request->validate(['address' => 'required|array', 'address.city' => 'required|string']);
    nestedSink($data['address']['city']);
}

/** @param array<string, string> $rules */
function dynamicRules(Request $request, array $rules): void {
    $data = $request->validate($rules);
    dynamicRulesSink($data['body'] ?? null);
}

/** @param array<string, string> $rules */
function spreadRules(Request $request, array $rules): void {
    $data = $request->validate(['id' => 'required|integer', ...$rules]);
    spreadRulesSink($data['body'] ?? null);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
