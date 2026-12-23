--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * User input is no secret: comparing it with another runtime string leaks nothing.
 */
function compareUserInputWithRuntimeString(\Illuminate\Http\Request $request, string $expected): bool {
    /** @var string $value */
    $value = $request->input('name');
    return $value === $expected;
}
?>
--EXPECTF--
