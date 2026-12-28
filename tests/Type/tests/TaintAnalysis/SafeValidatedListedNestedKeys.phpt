--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

// A parent with a plain `array` rule returns the listed children only; `array:id` allows no other key.

use Illuminate\Http\Request;

/** @psalm-taint-sink sql $_value */
function inlineSink(mixed $_value): void {}
/** @psalm-taint-sink sql $_value */
function arrayKeysSink(mixed $_value): void {}

function inline(Request $request): void {
    $data = $request->validate(['profile' => 'required|array', 'profile.id' => 'required|integer']);
    inlineSink($data['profile']);
}

function arrayKeys(Request $request): void {
    $data = $request->validate(['profile' => 'required|array:id', 'profile.id' => 'required|integer']);
    arrayKeysSink($data['profile']);
}
?>
--EXPECTF--
