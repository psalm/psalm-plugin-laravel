--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/** Rules that don't prove a field safe leave it tainted. Laravel returns the raw input in every case below.
 * Psalm 6 has no taint flow through `array_values()`, so the whole array reaches the sink here. */

/** @psalm-taint-sink sql $_value */
function unreadableRuleSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function acceptedIfSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function declinedIfSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function escapedDotSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function parentWithoutArrayRuleSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function clientKeysSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function numericRootSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function deepWildcardSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function deepWildcardBesideSafeSink(mixed $_value): void {}

function unreadableRule(Request $request, string $rule): void {
    $data = $request->validate(['id' => 'required|integer', 'name' => $rule]);
    unreadableRuleSink($data['name'] ?? null);
}

function acceptedIf(Request $request): void {
    acceptedIfSink($request->validate(['answer' => 'required|accepted_if:mode,confirm'])['answer']);
}

function declinedIf(Request $request): void {
    declinedIfSink($request->validate(['answer' => 'required|declined_if:mode,confirm'])['answer']);
}

function escapedDot(Request $request): void {
    escapedDotSink($request->validate(['v1\.name' => 'required|string']));
}

function parentWithoutArrayRule(Request $request): void {
    parentWithoutArrayRuleSink($request->validate(['profile' => 'required', 'profile.id' => 'required|uuid'])['profile']);
}

function clientKeys(Request $request): void {
    clientKeysSink($request->validate(['*.name' => 'required|string']));
}

function numericRoot(Request $request): void {
    numericRootSink($request->validate(['0.name' => 'required|string']));
}

function deepWildcard(Request $request): void {
    $data = $request->validate(['id' => 'required|integer', 'items.*.tags.*' => 'required|string']);
    deepWildcardSink($data['items'] ?? null);
}

function deepWildcardBesideSafe(Request $request): void {
    $data = $request->validate([
        'lines' => 'required|array',
        'lines.*.id' => 'required|uuid',
        'lines.*.notes.*' => 'required|string',
    ]);
    deepWildcardBesideSafeSink($data['lines']);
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
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
