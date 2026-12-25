--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Each field of the array from `validate()` carries the escape of its own rule. The last sink
 * proves that the array is tainted and that only the rule of the read field counts.
 */

/** @psalm-taint-sink header $_value */
function emailSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function uuidSink(string $_value): void {}
/** @psalm-taint-sink sql $_value */
function allowlistSink(string $_value): void {}
/** @psalm-taint-sink header $_value */
function nestedEmailSink(string $_value): void {}
/** @psalm-taint-sink header $_value */
function freeTextSink(string $_value): void {}

function store(Request $request): void {
    $data = $request->validate([
        'email' => 'required|email',
        'id' => 'required|uuid',
        'sort' => 'required|in:name,date',
        'owner' => 'required|array',
        'owner.email' => 'required|email',
        'name' => 'required|string',
    ]);

    emailSink($data['email']);
    uuidSink($data['id']);
    allowlistSink($data['sort']);
    nestedEmailSink($data['owner']['email']);
    freeTextSink($data['name']);
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
