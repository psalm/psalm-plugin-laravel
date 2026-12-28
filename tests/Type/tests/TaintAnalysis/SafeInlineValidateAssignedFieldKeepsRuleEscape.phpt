--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Each field of the array from `validate()` carries the escape of its own rule. The last two sinks,
 * each of a kind of its own, prove that only the rule of the read field counts.
 */

/** @psalm-taint-sink header $_value */
function emailSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function uuidSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function allowlistSink(string $_value): void {}
/** @psalm-taint-sink shell $_value */
function emailShellSink(string $_value): void {}
/** @psalm-taint-sink file $_value */
function freeTextSink(string $_value): void {}

function store(Request $request): void {
    $data = $request->validate([
        'email' => 'required|email',
        'id' => 'required|uuid',
        'sort' => 'required|in:name,date',
        'name' => 'required|string',
    ]);

    emailSink($data['email']);
    uuidSink($data['id']);
    allowlistSink($data['sort']);
    emailShellSink($data['email']);
    freeTextSink($data['name']);
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedFile on line %d: Detected tainted file handling
